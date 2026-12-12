<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * Covers the JSON filters and sorts of the public content API. The SQL differs
 * per driver, so CI runs this file on both SQLite and Postgres.
 */
class EntryQueryTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private string $apiKey;

    protected function setUp(): void
    {
        parent::setUp();

        $site = $this->makeSite();
        $collection = $this->makeCollection($site, 'products', [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text', 'is_required' => true],
            ['handle' => 'price', 'label' => 'Price', 'type' => 'number'],
            ['handle' => 'featured', 'label' => 'Featured', 'type' => 'boolean'],
            ['handle' => 'tags', 'label' => 'Tags', 'type' => 'select', 'options' => ['choices' => ['red', 'green', 'blue'], 'multiple' => true]],
            ['handle' => 'subtitle', 'label' => 'Subtitle', 'type' => 'text'],
        ]);

        $this->makeEntry($collection, ['title' => 'Cheap', 'price' => 9.5, 'featured' => false, 'tags' => ['red'], 'subtitle' => 'Small']);
        $this->makeEntry($collection, ['title' => 'Middle', 'price' => 10, 'featured' => true, 'tags' => ['red', 'green']]);
        $this->makeEntry($collection, ['title' => 'Pricey', 'price' => 100, 'featured' => true, 'tags' => ['blue'], 'subtitle' => 'Large']);

        [, $this->apiKey] = $this->makeKey($site);
    }

    public function test_number_fields_sort_by_value_not_as_text(): void
    {
        $this->assertTitles('sort=price', ['Cheap', 'Middle', 'Pricey']);
        $this->assertTitles('sort=-price', ['Pricey', 'Middle', 'Cheap']);
    }

    public function test_number_fields_compare_by_value(): void
    {
        $this->assertTitles('filter[price][gte]=10&sort=title', ['Middle', 'Pricey']);
        $this->assertTitles('filter[price][lt]=10', ['Cheap']);
        $this->assertTitles('filter[price]=100', ['Pricey']);
        $this->assertTitles('filter[price][ne]=10&sort=title', ['Cheap', 'Pricey']);
    }

    public function test_multiple_select_fields_match_any_item_in_the_list(): void
    {
        $this->assertTitles('filter[tags]=green', ['Middle']);
        $this->assertTitles('filter[tags][contains]=red&sort=title', ['Cheap', 'Middle']);
        $this->assertTitles('filter[tags][in]=green,blue&sort=title', ['Middle', 'Pricey']);
    }

    public function test_boolean_fields_filter_on_true_and_false(): void
    {
        $this->assertTitles('filter[featured]=true&sort=title', ['Middle', 'Pricey']);
        $this->assertTitles('filter[featured]=false', ['Cheap']);
    }

    public function test_contains_ignores_case(): void
    {
        $this->assertTitles('filter[title][contains]=PRIC', ['Pricey']);
    }

    public function test_null_filter_matches_missing_values(): void
    {
        $this->assertTitles('filter[subtitle][null]=true', ['Middle']);
        $this->assertTitles('filter[subtitle][null]=false&sort=title', ['Cheap', 'Pricey']);
    }

    public function test_text_fields_sort_alphabetically(): void
    {
        $this->assertTitles('sort=-title', ['Pricey', 'Middle', 'Cheap']);
    }

    /**
     * @param  list<string>  $titles
     */
    private function assertTitles(string $query, array $titles): TestResponse
    {
        $response = $this->withToken($this->apiKey)->getJson('/api/v1/content/products?'.$query)->assertOk();

        $this->assertSame($titles, $response->json('data.*.data.title'), $query);

        return $response;
    }
}
