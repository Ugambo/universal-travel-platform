<?php

namespace Tests\Feature\Operations;

use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    public function test_the_published_api_spec_matches_the_code(): void
    {
        // Fails after an endpoint, validation rule or API resource changes without
        // `php artisan api:docs` being run (docs/api.md, "Keeping the spec current").
        $this->artisan('api:docs', ['--check' => true])
            ->expectsOutput('docs/openapi.json is up to date.')
            ->assertSuccessful();
    }

    public function test_every_operation_is_described_and_declares_its_security(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('../docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $ids = [];
        foreach ($spec['paths'] as $path => $item) {
            foreach ($item as $method => $op) {
                $name = strtoupper($method).' '.$path;
                $this->assertNotSame('Not yet described.', $op['summary'] ?? 'Not yet described.', "{$name} needs a summary.");
                $this->assertArrayHasKey('security', $op, "{$name} must say whether it needs sign-in.");
                $this->assertNotEmpty(array_filter(array_keys($op['responses']), fn ($c) => str_starts_with((string) $c, '2')), "{$name} has no success response.");
                $ids[] = $op['operationId'];
            }
        }
        $this->assertSame(count($ids), count(array_unique($ids)), 'operationId values must be unique.');
    }

    public function test_the_generator_pages_are_not_served(): void
    {
        $this->get('/docs/api')->assertNotFound();
        $this->get('/docs/api.json')->assertNotFound();
        $this->assertSame([], array_values(array_filter(
            array_map(fn ($route) => $route->uri(), iterator_to_array(app('router')->getRoutes())),
            fn (string $uri) => str_contains($uri, 'scramble') || str_starts_with($uri, 'docs/'),
        )));
    }
}
