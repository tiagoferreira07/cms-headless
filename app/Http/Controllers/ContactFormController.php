<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Models\Site;
use App\Notifications\ContactFormSubmitted;
use App\Settings\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The contact form of the public site (block "contact-form"): POST /formularios/contacto.
 *
 * Saves the message in form_submissions (shown in the admin's Mensagens) and emails the site's
 * contact address, queued. Works without JavaScript: the visitor goes back to the page, to the form
 * (#contacto), with a success message or the errors and what they wrote. A request that asks for
 * JSON gets 201 {message} or 422.
 *
 * Against spam: a hidden "website" field that people leave empty (when it is filled, the answer is
 * the same as a success, but nothing is saved), and 5 messages per minute per IP.
 */
class ContactFormController extends Controller
{
    public const FORM = 'contacto';

    /** Error bag the contact form block reads, so its errors never mix with other forms. */
    public const ERROR_BAG = 'contacto';

    /** Session key the block reads to show its success message. */
    public const SENT = 'contact_form_sent';

    public const MAX_PER_MINUTE = 5;

    public function __invoke(Request $request, SiteSettings $settings): RedirectResponse|JsonResponse
    {
        $site = Site::query()->oldest()->first();
        abort_if($site === null, 404);

        $limiterKey = 'contact-form:'.$request->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_PER_MINUTE)) {
            return $this->tooManyAttempts($request, RateLimiter::availableIn($limiterKey));
        }
        RateLimiter::hit($limiterKey, 60);

        if (filled($request->input('website'))) {
            return $this->sent($request);
        }

        $validator = Validator::make($request->only(['name', 'email', 'message']), [
            'name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'name.required' => 'Escreva o seu nome.',
            'name.string' => 'Escreva o seu nome.',
            'name.max' => 'O nome pode ter até 200 caracteres.',
            'email.required' => 'Escreva o seu email.',
            'email.string' => 'Escreva o seu email.',
            'email.email' => 'Este email não parece estar certo.',
            'email.max' => 'O email pode ter até 255 caracteres.',
            'message.required' => 'Escreva a sua mensagem.',
            'message.string' => 'Escreva a sua mensagem.',
            'message.max' => 'A mensagem pode ter até 5000 caracteres.',
        ]);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->errorBag(self::ERROR_BAG)->redirectTo(self::formUrl($request));
        }

        $data = $validator->validated();
        $submission = new FormSubmission(['form' => self::FORM, 'data' => $data, 'ip_hash' => FormSubmission::hashIp($request->ip())]);
        $submission->site()->associate($site)->save();

        $email = $settings->values($site)['email'] ?? null;
        if (is_string($email) && $email !== '') {
            Notification::route('mail', $email)->notify(new ContactFormSubmitted($site->name, $data, $site->id));
        }

        return $this->sent($request);
    }

    /**
     * The page the form was sent from, at the form. Only a page of this site: anything else goes to the home page.
     */
    public static function formUrl(Request $request): string
    {
        $previous = parse_url(url()->previous());
        $sameSite = ($previous['host'] ?? null) === $request->getHost();

        // "/" plus the path without its leading slashes: "//outro.example" never becomes another host.
        return url($sameSite ? '/'.ltrim($previous['path'] ?? '', '/') : '/').'#'.self::FORM;
    }

    /**
     * Sends the visitor back to the form with one message for the whole form (too many messages,
     * page open for too long), keeping what they wrote.
     */
    public static function backWithFormError(Request $request, string $message): RedirectResponse
    {
        return redirect()->to(self::formUrl($request))
            ->withErrors(['form' => $message], self::ERROR_BAG)
            ->withInput($request->only(['name', 'email', 'message']));
    }

    private function sent(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Obrigado! A sua mensagem foi enviada.'], 201);
        }

        return redirect()->to(self::formUrl($request))->with(self::SENT, true);
    }

    private function tooManyAttempts(Request $request, int $seconds): RedirectResponse|JsonResponse
    {
        $message = 'Enviou várias mensagens seguidas. Tente outra vez daqui a um minuto.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 429, ['Retry-After' => $seconds]);
        }

        return self::backWithFormError($request, $message);
    }
}
