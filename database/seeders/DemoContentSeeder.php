<?php

namespace Database\Seeders;

use App\Actions\SaveEntry;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Example content for a client demo, in Portuguese: a home page, projects, team, articles
 * and contacts. Change it or remove it freely: it is only data, no code depends on it.
 */
class DemoContentSeeder extends Seeder
{
    public function __construct(private SaveEntry $save) {}

    public function run(Site $site, User $author): void
    {
        $home = $this->collection($site, 'Página inicial', 'pagina-inicial', 'singleton', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'subtitulo', 'label' => 'Subtítulo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem de destaque', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'botao_texto', 'label' => 'Texto do botão', 'type' => 'text'],
            ['handle' => 'botao_link', 'label' => 'Link do botão', 'type' => 'url'],
        ]);

        $projects = $this->collection($site, 'Projetos', 'projetos', 'collection', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['handle' => 'resumo', 'label' => 'Resumo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'categoria', 'label' => 'Categoria', 'type' => 'select', 'options' => ['choices' => ['Website', 'Branding', 'App']]],
            ['handle' => 'ano', 'label' => 'Ano', 'type' => 'number', 'options' => ['integer' => true]],
            ['handle' => 'link', 'label' => 'Link', 'type' => 'url'],
            ['handle' => 'descricao', 'label' => 'Descrição', 'type' => 'richtext'],
        ]);

        $team = $this->collection($site, 'Equipa', 'equipa', 'collection', 'nome', [
            ['handle' => 'nome', 'label' => 'Nome', 'type' => 'text', 'is_required' => true],
            ['handle' => 'cargo', 'label' => 'Cargo', 'type' => 'text'],
            ['handle' => 'foto', 'label' => 'Foto', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'bio', 'label' => 'Biografia', 'type' => 'textarea'],
        ]);

        $articles = $this->collection($site, 'Artigos', 'artigos', 'collection', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'resumo', 'label' => 'Resumo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'autor', 'label' => 'Autor', 'type' => 'relation', 'options' => ['collection' => 'equipa']],
            ['handle' => 'destaque', 'label' => 'Em destaque', 'type' => 'boolean'],
            ['handle' => 'conteudo', 'label' => 'Conteúdo', 'type' => 'richtext'],
        ]);

        $contacts = $this->collection($site, 'Contactos', 'contactos', 'singleton', 'email', [
            ['handle' => 'email', 'label' => 'Email', 'type' => 'email'],
            ['handle' => 'telefone', 'label' => 'Telefone', 'type' => 'text'],
            ['handle' => 'morada', 'label' => 'Morada', 'type' => 'textarea'],
            ['handle' => 'horario', 'label' => 'Horário', 'type' => 'text'],
            ['handle' => 'instagram', 'label' => 'Instagram', 'type' => 'url'],
            ['handle' => 'linkedin', 'label' => 'LinkedIn', 'type' => 'url'],
        ]);

        $this->entry($home, $author, [
            'titulo' => 'Criamos marcas e sites que as pessoas lembram',
            'subtitulo' => 'Este é um site de demonstração. Todo o texto e as imagens vêm do CMS: muda-os no painel e vê a página atualizar.',
            'imagem' => $this->image($site, $author, 'destaque.png', [37, 99, 235], 'Imagem de destaque'),
            'botao_texto' => 'Ver projetos',
            'botao_link' => url('/#projetos'),
        ]);

        $palette = [[234, 88, 12], [22, 163, 74], [147, 51, 234], [219, 39, 119]];
        $projectData = [
            ['Website da Padaria Central', 'Padaria Central', 'Website', 2026, 'Loja online e encomendas para levantar na loja.'],
            ['Nova identidade da Quinta do Vale', 'Quinta do Vale', 'Branding', 2025, 'Logótipo, rótulos e guia de marca para uma quinta do Douro.'],
            ['App de reservas Mesa Já', 'Mesa Já', 'App', 2025, 'Reservas de restaurante em três toques, para iOS e Android.'],
            ['Portal da Associação Remar', 'Associação Remar', 'Website', 2024, 'Notícias, calendário de provas e área de sócios.'],
        ];
        foreach ($projectData as $i => [$title, $client, $category, $year, $summary]) {
            $this->entry($projects, $author, [
                'titulo' => $title,
                'cliente' => $client,
                'resumo' => $summary,
                'imagem' => $this->image($site, $author, Str::slug($title).'.png', $palette[$i], $title),
                'categoria' => $category,
                'ano' => $year,
                'link' => 'https://example.com',
                'descricao' => "<p>{$summary}</p><p>O desafio, o processo e o resultado ficam aqui, com o detalhe que o cliente quiser mostrar.</p>",
            ], published: now()->subWeeks($i + 1));
        }

        $people = [];
        foreach ([['Ana Silva', 'Diretora criativa'], ['Rui Costa', 'Programador'], ['Marta Sousa', 'Designer']] as $i => [$name, $role]) {
            $people[] = $this->entry($team, $author, [
                'nome' => $name,
                'cargo' => $role,
                'foto' => $this->image($site, $author, Str::slug($name).'.png', [71 + $i * 30, 85, 105], $name, 600, 600),
                'bio' => "{$name} trabalha connosco como ".mb_strtolower($role).'.',
            ]);
        }

        $articleData = [
            ['Cinco dicas para um site mais rápido', true],
            ['Como escolher as cores da tua marca', false],
            ['Lançámos o novo site da Padaria Central', false],
        ];
        foreach ($articleData as $i => [$title, $featured]) {
            $this->entry($articles, $author, [
                'titulo' => $title,
                'resumo' => 'Um artigo de exemplo para mostrar como o blog funciona.',
                'imagem' => $this->image($site, $author, Str::slug($title).'.png', $palette[($i + 1) % 4], $title),
                'autor' => $people[$i % count($people)]->id,
                'destaque' => $featured,
                'conteudo' => '<h2>Introdução</h2><p>Este texto foi escrito no editor do painel.</p><ul><li>Primeiro ponto</li><li>Segundo ponto</li></ul>',
            ], published: now()->subDays(($i + 1) * 5));
        }
        $this->entry($articles, $author, [
            'titulo' => 'Rascunho: novidades para o próximo mês',
            'resumo' => 'Este artigo é um rascunho: só aparece no painel e na pré-visualização.',
        ], status: 'draft');

        $this->entry($contacts, $author, [
            'email' => 'ola@example.com',
            'telefone' => '+351 210 000 000',
            'morada' => "Rua de Exemplo, 123\n1000-000 Lisboa",
            'horario' => 'Segunda a sexta, 9h–18h',
            'instagram' => 'https://instagram.com/',
            'linkedin' => 'https://linkedin.com/',
        ]);
    }

    /** @param  list<array<string, mixed>>  $fields */
    private function collection(Site $site, string $name, string $handle, string $kind, string $slugFrom, array $fields): ContentCollection
    {
        $collection = $site->collections()->create([
            'name' => $name, 'handle' => $handle, 'kind' => $kind, 'settings' => ['slug_from' => $slugFrom],
        ]);
        foreach ($fields as $i => $field) {
            $collection->fields()->create($field + ['sort_order' => $i]);
        }

        return $collection->load('fields');
    }

    /** @param  array<string, mixed>  $data */
    private function entry(ContentCollection $collection, User $author, array $data, string $status = 'published', mixed $published = null): Entry
    {
        return ($this->save)($collection, null, array_filter([
            'status' => $status,
            'published_at' => $published?->toIso8601String(),
            'data' => array_filter($data, fn ($value) => $value !== null),
        ], fn ($value) => $value !== null), $author);
    }

    /**
     * A plain colored placeholder image, saved to the media library.
     * Returns null when PHP has no GD extension: the content is seeded without images.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function image(Site $site, User $author, string $filename, array $rgb, string $alt, int $width = 1200, int $height = 800): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        $light = imagecolorallocatealpha($image, 255, 255, 255, 100);
        imagefilledellipse($image, (int) ($width * 0.75), (int) ($height * 0.3), (int) ($width * 0.7), (int) ($width * 0.7), $light);
        imagefilledellipse($image, (int) ($width * 0.15), (int) ($height * 0.9), (int) ($width * 0.4), (int) ($width * 0.4), $light);

        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        $disk = config('cms.media.disk');
        $path = 'sites/'.$site->id.'/demo/'.Str::random(20).'.png';
        Storage::disk($disk)->put($path, $png);

        $media = new Media(['alt' => $alt]);
        $media->forceFill([
            'site_id' => $site->id,
            'disk' => $disk,
            'path' => $path,
            'filename' => $filename,
            'mime_type' => 'image/png',
            'size' => strlen($png),
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $author->id,
        ])->save();

        return $media->id;
    }
}
