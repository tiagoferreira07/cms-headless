<?php

namespace Database\Seeders;

use App\Actions\SaveEntry;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Site;
use App\Models\User;
use GdImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Example content for a client demo, in Portuguese: a small design studio from Porto
 * with a home page, projects, team, articles and contacts.
 * Change it or remove it freely: it is only data, no code depends on it.
 */
class DemoContentSeeder extends Seeder
{
    private const PAPER = [242, 239, 233];

    private const INK = [26, 26, 23];

    private const RUST = [194, 65, 12];

    private const SAND = [222, 205, 170];

    private const OLIVE = [86, 96, 64];

    private const SLATE = [70, 88, 104];

    public function __construct(private SaveEntry $save) {}

    public function run(Site $site, User $author): void
    {
        $home = $this->collection($site, 'Página inicial', 'pagina-inicial', 'singleton', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'titulo_destaque', 'label' => 'Fim do título (em itálico)', 'type' => 'text'],
            ['handle' => 'subtitulo', 'label' => 'Subtítulo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem de destaque', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'legenda', 'label' => 'Legenda da imagem', 'type' => 'text'],
            ['handle' => 'sobre', 'label' => 'Sobre nós', 'type' => 'textarea'],
            ['handle' => 'servicos', 'label' => 'Serviços', 'type' => 'select', 'options' => [
                'multiple' => true,
                'choices' => ['Identidade visual', 'Websites', 'Lojas online', 'Aplicações', 'Direção de arte', 'Fotografia'],
            ]],
        ]);

        $projects = $this->collection($site, 'Projetos', 'projetos', 'collection', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['handle' => 'resumo', 'label' => 'Resumo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'categoria', 'label' => 'Categoria', 'type' => 'select', 'options' => ['choices' => ['Website', 'Identidade', 'Loja online', 'App']]],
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
            'titulo' => 'Desenhamos marcas e sites para negócios',
            'titulo_destaque' => 'que fazem as coisas bem.',
            'subtitulo' => 'Somos um estúdio pequeno no Porto. Trabalhamos com padarias, quintas, clubes e restaurantes que querem uma presença online à altura do que fazem.',
            'imagem' => $this->image($site, $author, 'estudio.png', 'Composição gráfica com um arco laranja', 'arch', 1600, 900),
            'legenda' => 'Rua do Almada, Porto. O estúdio desde 2014.',
            'sobre' => 'Começamos sempre por ouvir. Passamos tempo no negócio do cliente antes de desenhar a primeira página, e entregamos sites que a equipa dele consegue atualizar sozinha.',
            'servicos' => ['Identidade visual', 'Websites', 'Lojas online', 'Direção de arte'],
        ]);

        $projectData = [
            ['Padaria Central', 'Uma loja online para encomendar pão de véspera', 'Loja online', 2026, 'circles',
                'Encomendas feitas até às 20h e levantadas na loja às 7h. Em seis meses, as encomendas online passaram a ser um quarto das vendas da manhã.'],
            ['Quinta do Vale Escuro', 'Identidade e rótulos para uma quinta do Douro', 'Identidade', 2025, 'stripes',
                'Um logótipo desenhado a partir das curvas de nível da quinta, aplicado a sete rótulos e à loja de vinhos no Pinhão.'],
            ['Mesa Já', 'Reservas de restaurante em três toques', 'App', 2025, 'tiles',
                'Uma app para 40 restaurantes do Porto e de Lisboa. O cliente escolhe a hora, o número de pessoas e recebe a confirmação por SMS.'],
            ['Clube Naval do Douro', 'Um site novo para um clube com 90 anos', 'Website', 2024, 'sun',
                'Calendário de regatas, inscrições nas aulas de vela e uma área de sócios. A secretaria publica tudo sem pedir ajuda.'],
        ];
        foreach ($projectData as $i => [$client, $title, $category, $year, $composition, $summary]) {
            $this->entry($projects, $author, [
                'titulo' => $title,
                'cliente' => $client,
                'resumo' => $summary,
                'imagem' => $this->image($site, $author, Str::slug($client).'.png', "Imagem do projeto {$client}", $composition),
                'categoria' => $category,
                'ano' => $year,
                'link' => 'https://example.com',
                'descricao' => "<p>{$summary}</p><p>Aqui entra o caso completo: o ponto de partida, as decisões e o resultado, com as imagens que o cliente quiser mostrar.</p>",
            ], published: now()->subWeeks($i + 1));
        }

        $people = [];
        $peopleData = [
            ['Inês Moreira', 'Direção criativa', 'Fundou o estúdio em 2014, depois de oito anos em agências de Lisboa.'],
            ['Tomás Ribeiro', 'Desenvolvimento', 'Faz os sites e as apps. Gosta de páginas que abrem num segundo.'],
            ['Joana Lobo', 'Design gráfico', 'Desenha identidades, rótulos e tudo o que se imprime.'],
            ['Duarte Fonseca', 'Gestão de projeto', 'Fala com os clientes todas as semanas e garante que os prazos se cumprem.'],
        ];
        foreach ($peopleData as [$name, $role, $bio]) {
            $people[] = $this->entry($team, $author, ['nome' => $name, 'cargo' => $role, 'bio' => $bio]);
        }

        $articleData = [
            ['O que mudou no site da Padaria Central seis meses depois', true, 'circles'],
            ['Porque é que um site rápido vende mais', false, 'stripes'],
            ['Como escolher as cores de uma marca sem seguir modas', false, 'tiles'],
        ];
        foreach ($articleData as $i => [$title, $featured, $composition]) {
            $this->entry($articles, $author, [
                'titulo' => $title,
                'resumo' => 'Uma nota curta sobre o nosso trabalho, escrita no editor do painel.',
                'imagem' => $this->image($site, $author, Str::slug($title).'.png', $title, $composition),
                'autor' => $people[$i % count($people)]->id,
                'destaque' => $featured,
                'conteudo' => '<p>Este texto foi escrito no editor do painel, com títulos, listas e ligações.</p><h2>O ponto de partida</h2><p>Cada artigo tem um autor da equipa, uma imagem e um resumo para a listagem.</p><ul><li>Publica-se já ou agenda-se para mais tarde.</li><li>Cada gravação fica no histórico.</li></ul>',
            ], published: now()->subDays(($i + 1) * 6));
        }
        $this->entry($articles, $author, [
            'titulo' => 'Rascunho: balanço do ano',
            'resumo' => 'Este artigo é um rascunho: só aparece no painel e na pré-visualização.',
        ], status: 'draft');

        $this->entry($contacts, $author, [
            'email' => 'ola@oficinanorte.pt',
            'telefone' => '+351 222 000 000',
            'morada' => "Rua do Almada, 120, 2.º\n4050-031 Porto",
            'horario' => 'Segunda a sexta, das 9h30 às 18h',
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
     * A flat geometric poster (arch, circles, stripes, tiles or sun) with print grain, saved to the media library.
     * Returns null when PHP has no GD extension: the content is seeded without images.
     */
    private function image(Site $site, User $author, string $filename, string $alt, string $composition, int $width = 1200, int $height = 900): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $image = imagecreatetruecolor($width, $height);
        $color = fn (array $rgb) => imagecolorallocate($image, ...$rgb);
        [$w, $h] = [$width, $height];

        match ($composition) {
            'arch' => (function () use ($image, $color, $w, $h) {
                imagefill($image, 0, 0, $color(self::SAND));
                $archWidth = (int) ($h * 0.62);
                $left = (int) ($w * 0.56);
                imagefilledrectangle($image, $left, (int) ($h * 0.42), $left + $archWidth, $h, $color(self::RUST));
                imagefilledellipse($image, $left + intdiv($archWidth, 2), (int) ($h * 0.42), $archWidth, $archWidth, $color(self::RUST));
                imagefilledellipse($image, (int) ($w * 0.2), (int) ($h * 0.3), (int) ($h * 0.16), (int) ($h * 0.16), $color(self::INK));
                imagefilledrectangle($image, 0, (int) ($h * 0.86), $w, $h, $color(self::INK));
            })(),
            'circles' => (function () use ($image, $color, $w, $h) {
                imagefill($image, 0, 0, $color(self::OLIVE));
                imagefilledellipse($image, (int) ($w * 0.38), (int) ($h * 0.55), (int) ($h * 0.75), (int) ($h * 0.75), $color(self::SAND));
                imagefilledellipse($image, (int) ($w * 0.62), (int) ($h * 0.45), (int) ($h * 0.75), (int) ($h * 0.75), $color(self::RUST));
            })(),
            'stripes' => (function () use ($image, $color, $w, $h) {
                imagefill($image, 0, 0, $color(self::PAPER));
                $x = (int) ($w * 0.08);
                foreach ([0.05, 0.02, 0.09, 0.015, 0.04, 0.12, 0.025] as $i => $band) {
                    $bandWidth = (int) ($w * $band);
                    imagefilledrectangle($image, $x, 0, $x + $bandWidth, $h, $color($i === 5 ? self::SLATE : self::INK));
                    $x += $bandWidth + (int) ($w * 0.05);
                }
                imagefilledellipse($image, (int) ($w * 0.78), (int) ($h * 0.3), (int) ($h * 0.3), (int) ($h * 0.3), $color(self::RUST));
            })(),
            'tiles' => (function () use ($image, $color, $w, $h) {
                // Quarter circles turned cell by cell, like a wall of azulejos.
                $size = intdiv($h, 4);
                $corners = [[0, 0, 0], [1, 0, 90], [1, 1, 180], [0, 1, 270]];
                for ($row = 0; $row * $size < $h; $row++) {
                    for ($col = 0; $col * $size < $w; $col++) {
                        [$x, $y] = [$col * $size, $row * $size];
                        $dark = ($row + $col) % 2 === 0;
                        imagefilledrectangle($image, $x, $y, $x + $size, $y + $size, $color($dark ? self::SLATE : self::PAPER));
                        [$cornerX, $cornerY, $start] = $corners[($row * 3 + $col) % 4];
                        imagefilledarc($image, $x + $cornerX * $size, $y + $cornerY * $size, $size * 2, $size * 2, $start, $start + 90,
                            $color(($row + $col) % 5 === 0 ? self::RUST : ($dark ? self::PAPER : self::SLATE)), IMG_ARC_PIE);
                    }
                }
            })(),
            default => (function () use ($image, $color, $w, $h) {
                imagefill($image, 0, 0, $color(self::INK));
                imagefilledellipse($image, intdiv($w, 2), (int) ($h * 0.62), (int) ($h * 0.7), (int) ($h * 0.7), $color(self::RUST));
                imagefilledrectangle($image, 0, (int) ($h * 0.62), $w, $h, $color(self::SLATE));
                for ($line = 0; $line < 5; $line++) {
                    $y = (int) ($h * (0.68 + $line * 0.06));
                    imagefilledrectangle($image, (int) ($w * (0.3 + $line * 0.03)), $y, (int) ($w * (0.7 - $line * 0.03)), $y + 4, $color(self::SAND));
                }
            })(),
        };

        $this->addGrain($image, $width, $height);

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

    /** Light and dark specks, like a risograph print, so the flat shapes do not look digital. */
    private function addGrain(GdImage $image, int $width, int $height): void
    {
        $dark = imagecolorallocatealpha($image, 0, 0, 0, 105);
        $light = imagecolorallocatealpha($image, 255, 255, 255, 105);
        $specks = intdiv($width * $height, 9);
        for ($i = 0; $i < $specks; $i++) {
            imagesetpixel($image, mt_rand(0, $width - 1), mt_rand(0, $height - 1), $i % 2 ? $dark : $light);
        }
    }
}
