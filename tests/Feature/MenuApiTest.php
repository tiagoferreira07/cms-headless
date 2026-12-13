<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class MenuApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
    }

    private function url(string $suffix = ''): string
    {
        return "/api/admin/sites/{$this->site->id}/menus".$suffix;
    }

    public function test_saving_a_menu_replaces_its_tree_and_maps_new_item_ids_to_parents(): void
    {
        $page = Page::factory()->for($this->site)->create(['title' => 'Serviços']);
        $menu = Menu::factory()->for($this->site)->create(['handle' => 'topo']);
        $old = MenuItem::factory()->for($menu)->create(['label' => 'Antigo']);
        $kept = MenuItem::factory()->for($menu)->create(['label' => 'Blog']);

        $this->putJson($this->url("/{$menu->id}"), ['name' => 'Topo', 'items' => [
            ['id' => 'new-1', 'parent_id' => null, 'label' => 'Serviços', 'type' => 'page', 'page_id' => $page->id],
            ['id' => 'new-2', 'parent_id' => 'new-1', 'label' => 'Orçamento', 'type' => 'url', 'url' => '/contactos#orcamento'],
            ['id' => $kept->id, 'parent_id' => null, 'label' => 'Notas', 'type' => 'url', 'url' => 'https://blog.example.com', 'open_in_new_tab' => true],
        ]])->assertOk()->assertJsonCount(3, 'items');

        $items = $menu->items()->get()->keyBy('label');
        $this->assertSame($items['Serviços']->id, $items['Orçamento']->parent_id);
        $this->assertSame($kept->id, $items['Notas']->id);
        $this->assertModelMissing($old);
    }

    public function test_menu_items_are_checked_for_their_target_and_for_loops(): void
    {
        $menu = Menu::factory()->for($this->site)->create();
        $foreignPage = Page::factory()->create();

        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => 'a', 'parent_id' => null, 'label' => 'Página', 'type' => 'page', 'page_id' => $foreignPage->id],
            ['id' => 'b', 'parent_id' => null, 'label' => 'Link', 'type' => 'url', 'url' => 'javascript:alert(1)'],
            ['id' => 'c', 'parent_id' => null, 'label' => 'Vazio', 'type' => 'url'],
        ]])->assertJsonValidationErrors(['items.0.page_id', 'items.1.url', 'items.2.url']);

        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => 'a', 'parent_id' => 'b', 'label' => 'A', 'type' => 'url', 'url' => '/a'],
            ['id' => 'b', 'parent_id' => 'a', 'label' => 'B', 'type' => 'url', 'url' => '/b'],
        ]])->assertJsonValidationErrors('items.0.parent_id');
    }

    public function test_a_menu_can_be_saved_again_after_a_page_in_it_was_deleted(): void
    {
        $services = Page::factory()->for($this->site)->create(['title' => 'Serviços']);
        $about = Page::factory()->for($this->site)->create(['title' => 'Sobre']);
        $menu = Menu::factory()->for($this->site)->create(['handle' => 'topo']);
        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => 'new-1', 'parent_id' => null, 'label' => 'Serviços', 'type' => 'page', 'page_id' => $services->id],
            ['id' => 'new-2', 'parent_id' => 'new-1', 'label' => 'Orçamento', 'type' => 'url', 'url' => '/contactos'],
            ['id' => 'new-3', 'parent_id' => null, 'label' => 'Sobre', 'type' => 'page', 'page_id' => $about->id],
        ]])->assertOk();
        $this->deleteJson("/api/admin/sites/{$this->site->id}/pages/{$services->id}")->assertNoContent();

        $items = $this->getJson($this->url("/{$menu->id}"))->assertOk()->json('items');
        $this->putJson($this->url("/{$menu->id}"), ['items' => $items])->assertOk()->assertJsonCount(2, 'items');

        $saved = $menu->items()->get()->keyBy('label');
        $this->assertSame(['Orçamento', 'Sobre'], $saved->keys()->sort()->values()->all());
        $this->assertNull($saved['Orçamento']->parent_id);
    }

    public function test_a_link_changed_from_a_deleted_page_to_an_address_keeps_no_page(): void
    {
        $deleted = Page::factory()->for($this->site)->create();
        $deleted->delete();
        $otherSite = Page::factory()->for($this->makeSite('outro'))->create();
        $menu = Menu::factory()->for($this->site)->create();

        // The editor keeps the old page_id when the type changes to URL: it is ignored, not checked.
        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => 'new-1', 'parent_id' => null, 'label' => 'Loja', 'type' => 'url', 'url' => 'https://loja.example.com', 'page_id' => $deleted->id],
            ['id' => 'new-2', 'parent_id' => null, 'label' => 'Blogue', 'type' => 'url', 'url' => '/blogue', 'page_id' => $otherSite->id, 'entry_id' => 'x'],
        ]])->assertOk()->assertJsonCount(2, 'items');

        $this->assertSame([null, null], $menu->items()->orderBy('sort_order')->pluck('page_id')->all());
    }

    public function test_a_loop_through_items_of_deleted_pages_is_refused_instead_of_hanging(): void
    {
        $deleted = Page::factory()->for($this->site)->create();
        $deleted->delete();
        $menu = Menu::factory()->for($this->site)->create();

        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => 'a', 'parent_id' => 'a', 'label' => 'A', 'type' => 'page', 'page_id' => $deleted->id],
            ['id' => 'c', 'parent_id' => 'a', 'label' => 'C', 'type' => 'url', 'url' => '/c'],
        ]])->assertJsonValidationErrors('items.0.parent_id');

        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => 'a', 'parent_id' => 'b', 'label' => 'A', 'type' => 'page', 'page_id' => $deleted->id],
            ['id' => 'b', 'parent_id' => 'a', 'label' => 'B', 'type' => 'page', 'page_id' => $deleted->id],
            ['id' => 'c', 'parent_id' => 'b', 'label' => 'C', 'type' => 'url', 'url' => '/c'],
        ]])->assertJsonValidationErrors('items.0.parent_id');
    }

    public function test_item_values_that_are_not_text_get_422_not_500(): void
    {
        $menu = Menu::factory()->for($this->site)->create();

        $this->putJson($this->url("/{$menu->id}"), ['items' => [
            ['id' => ['x'], 'parent_id' => ['y'], 'label' => 'A', 'type' => ['page'], 'page_id' => ['z']],
        ]])->assertJsonValidationErrors(['items.0.id', 'items.0.parent_id', 'items.0.type']);
    }

    public function test_handles_are_unique_per_site_and_viewers_cannot_change_menus(): void
    {
        Menu::factory()->for($this->site)->create(['handle' => 'topo']);

        $this->postJson($this->url(), ['handle' => 'topo', 'name' => 'Outro'])->assertJsonValidationErrors('handle');
        $this->postJson($this->url(), ['handle' => 'rodape', 'name' => 'Rodapé'])->assertCreated();
        $this->getJson($this->url())->assertOk()->assertJsonCount(2, 'data');

        Sanctum::actingAs($this->member($this->site, Role::VIEWER));
        $this->postJson($this->url(), ['handle' => 'lateral', 'name' => 'Lateral'])->assertForbidden();
    }
}
