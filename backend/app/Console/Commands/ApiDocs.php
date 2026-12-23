<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Rebuilds docs/openapi.json.
 *
 * Two sources, each owning its part of every operation:
 * - written by hand, kept from the file itself: operationId, tags, summary, description,
 *   security, parameter descriptions, error responses, and the components below;
 * - generated from the code by Scramble (a development dependency): request bodies from the
 *   validation rules, success responses from the API resources and controllers, path and
 *   query parameters, and the schemas they use.
 *
 * Run it after changing an endpoint; `--check` (run by the test suite) fails when the file is
 * out of date. docs/api.md explains how to document a new endpoint.
 */
class ApiDocs extends Command
{
    protected $signature = 'api:docs {--check : Fail if docs/openapi.json is out of date, without writing it}';

    protected $description = 'Rebuild docs/openapi.json: hand-written descriptions plus request and response formats generated from the code';

    /** Components written by hand; every other schema is regenerated on each run. */
    private const HAND_SCHEMAS = ['Error', 'ValidationError'];

    /** Scramble's error responses, and the hand-written response each one is documented as. */
    private const ERROR_RESPONSES = [
        'ValidationException' => 'ValidationError',
        'AuthenticationException' => 'Unauthenticated',
        'ModelNotFoundException' => 'NotFound',
        'AuthorizationException' => 'Forbidden',
    ];

    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public function handle(): int
    {
        $file = base_path('../docs/openapi.json');
        if (! is_file($file)) {
            $this->error("{$file} not found.");

            return self::FAILURE;
        }

        $current = (string) file_get_contents($file);
        $merged = $this->encode($this->merge($this->decode($current), $this->generate()));

        if ($this->option('check')) {
            if ($merged === $current) {
                $this->info('docs/openapi.json is up to date.');

                return self::SUCCESS;
            }
            $this->error('docs/openapi.json is out of date: run `php artisan api:docs` and commit the result.');

            return self::FAILURE;
        }

        file_put_contents($file, $merged);
        $this->info('docs/openapi.json rebuilt.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function generate(): array
    {
        if (! array_key_exists('scramble:export', Artisan::all())) {
            throw new RuntimeException('Scramble is not installed: run composer install with development dependencies.');
        }
        $path = tempnam(sys_get_temp_dir(), 'openapi');
        try {
            Artisan::call('scramble:export', ['--path' => $path]);

            return $this->decode((string) file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  array<string, mixed>  $hand
     * @param  array<string, mixed>  $generated
     * @return array<string, mixed>
     */
    private function merge(array $hand, array $generated): array
    {
        $handOps = [];
        foreach ($hand['paths'] as $path => $item) {
            foreach (self::METHODS as $method) {
                if (isset($item[$method])) {
                    $handOps[$method.' '.$this->shape($path)] = $item[$method];
                }
            }
        }

        $schemas = array_intersect_key($hand['components']['schemas'] ?? [], array_flip(self::HAND_SCHEMAS));
        $generatedSchemas = $generated['components']['schemas'] ?? [];
        $oldSchemas = $hand['components']['schemas'] ?? [];

        $paths = [];
        $undocumented = [];
        foreach ($generated['paths'] as $path => $item) {
            foreach (self::METHODS as $method) {
                if (! isset($item[$method])) {
                    continue;
                }
                $gen = $item[$method];
                $key = $method.' '.$this->shape($path);
                if (! isset($handOps[$key])) {
                    $undocumented[] = strtoupper($method).' '.$path;
                    $op = ['tags' => $gen['tags'] ?? [], 'summary' => 'Not yet described.'];
                } else {
                    $op = $handOps[$key];
                }
                $old = $handOps[$key] ?? [];

                $op['parameters'] = $this->parameters($old['parameters'] ?? [], $gen['parameters'] ?? [], $hand['components']['parameters'] ?? []);
                if ($op['parameters'] === []) {
                    unset($op['parameters']);
                }

                unset($op['requestBody']);
                if (isset($gen['requestBody'])) {
                    $op['requestBody'] = $gen['requestBody'];
                    $this->keepDescriptions($op['requestBody'], $old['requestBody'] ?? [], $generatedSchemas, $oldSchemas);
                } elseif (isset($old['requestBody'])) {
                    $op['requestBody'] = $old['requestBody'];
                }

                $op['responses'] = $this->responses($old['responses'] ?? [], $gen['responses'] ?? [], $hand['components']['responses'] ?? []);
                $op['operationId'] ??= $this->operationId($method, $path);
                if (! array_key_exists('security', $op) && isset($gen['responses']['401'])) {
                    $op['security'] = [['sessionCookie' => []]];
                }
                $paths[$path][$method] = $this->order($op);
            }
        }

        foreach ($generatedSchemas as $name => $schema) {
            $schemas[$name] = $schema;
        }
        ksort($schemas);

        if ($undocumented !== []) {
            $this->warn('Add a summary and description for: '.implode(', ', $undocumented));
        }

        $doc = $hand;
        $doc['paths'] = $paths;
        $doc['components']['schemas'] = $schemas;

        return $doc;
    }

    /**
     * Path and query parameters come from the code; a description written by hand is kept.
     *
     * @param  list<array<string, mixed>>  $old
     * @param  list<array<string, mixed>>  $generated
     * @param  array<string, array<string, mixed>>  $components
     * @return list<array<string, mixed>>
     */
    private function parameters(array $old, array $generated, array $components): array
    {
        $refs = [];
        $described = [];
        $oldPath = [];
        foreach ($old as $param) {
            if (isset($param['$ref'])) {
                $resolved = $components[basename($param['$ref'])] ?? null;
                if ($resolved !== null) {
                    $refs[$resolved['in'].':'.$resolved['name']] = $param;
                }

                continue;
            }
            if (($param['in'] ?? null) === 'path') {
                $oldPath[] = $param;
            } elseif (isset($param['description'])) {
                $described[$param['in'].':'.$param['name']] = $param['description'];
            }
        }

        $out = [];
        $seen = [];
        $pathIndex = 0;
        foreach ($generated as $param) {
            $id = $param['in'].':'.$param['name'];
            $seen[$id] = true;
            if (isset($refs[$id])) {
                $out[] = $refs[$id];

                continue;
            }
            if ($param['in'] === 'path') {
                $before = $oldPath[$pathIndex++] ?? null;
                if (! isset($param['description']) && isset($before['description'])) {
                    $param['description'] = $before['description'];
                }
            } elseif (! isset($param['description']) && isset($described[$id])) {
                $param['description'] = $described[$id];
            }
            $out[] = $param;
        }
        // Hand-written shared parameters the code does not show (headers, list paging).
        foreach ($refs as $id => $param) {
            if (! isset($seen[$id])) {
                $out[] = $param;
            }
        }

        return $out;
    }

    /**
     * Success responses come from the code; error responses written by hand are kept, and
     * errors only the code knows about are added in the hand-written form.
     *
     * @param  array<string, array<string, mixed>>  $old
     * @param  array<string, array<string, mixed>>  $generated
     * @param  array<string, mixed>  $components
     * @return array<string, array<string, mixed>>
     */
    private function responses(array $old, array $generated, array $components): array
    {
        $out = [];
        $generatedSuccess = array_filter($generated, fn ($code) => str_starts_with((string) $code, '2'), ARRAY_FILTER_USE_KEY);
        $oldSuccess = array_values(array_filter($old, fn ($code) => str_starts_with((string) $code, '2'), ARRAY_FILTER_USE_KEY));

        foreach ($generatedSuccess as $code => $response) {
            $description = $old[$code]['description'] ?? $oldSuccess[0]['description'] ?? '';
            $response['description'] = $description !== '' ? $description : (($response['description'] ?? '') !== '' ? $response['description'] : 'Success');
            $out[(string) $code] = $response;
        }
        if ($out === []) {
            foreach ($old as $code => $response) {
                if (str_starts_with((string) $code, '2')) {
                    $out[(string) $code] = $response;
                }
            }
        }

        foreach ($old as $code => $response) {
            if (! str_starts_with((string) $code, '2')) {
                $out[(string) $code] = $response;
            }
        }
        foreach ($generated as $code => $response) {
            $code = (string) $code;
            if (str_starts_with($code, '2') || isset($out[$code])) {
                continue;
            }
            $mapped = $this->handError($code, $response, $components);
            if ($mapped !== null) {
                $out[$code] = $mapped;
            }
        }

        uksort($out, fn ($a, $b) => strcmp((string) $a, (string) $b));

        return $out;
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $components
     * @return array<string, mixed>|null
     */
    private function handError(string $code, array $response, array $components): ?array
    {
        if (isset($response['$ref'])) {
            $name = self::ERROR_RESPONSES[basename($response['$ref'])] ?? null;

            return $name !== null && isset($components[$name]) ? ['$ref' => '#/components/responses/'.$name] : null;
        }
        $byStatus = ['401' => 'Unauthenticated', '403' => 'Forbidden', '404' => 'NotFound', '422' => 'ValidationError', '429' => 'TooManyRequests'];
        $name = $byStatus[$code] ?? null;
        if ($name !== null && isset($components[$name])) {
            return ['$ref' => '#/components/responses/'.$name];
        }

        return ['description' => ($response['description'] ?? '') !== '' ? $response['description'] : 'Error',
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
    }

    /**
     * Copies property descriptions written by hand into the generated body schema, where the
     * code gives none.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $generatedSchemas
     * @param  array<string, mixed>  $oldSchemas
     */
    private function keepDescriptions(array &$body, array $old, array &$generatedSchemas, array $oldSchemas): void
    {
        $oldSchema = $old['content']['application/json']['schema'] ?? null;
        if (isset($oldSchema['$ref'])) {
            $oldSchema = $oldSchemas[basename($oldSchema['$ref'])] ?? null;
        }
        $descriptions = [];
        foreach ($oldSchema['properties'] ?? [] as $name => $property) {
            if (isset($property['description'])) {
                $descriptions[$name] = $property['description'];
            }
        }
        if ($descriptions === []) {
            return;
        }
        foreach ($body['content'] ?? [] as $type => $content) {
            $schema = $content['schema'] ?? [];
            if (isset($schema['$ref'])) {
                $name = basename($schema['$ref']);
                if (isset($generatedSchemas[$name])) {
                    $generatedSchemas[$name] = $this->describe($generatedSchemas[$name], $descriptions);
                }
            } else {
                $body['content'][$type]['schema'] = $this->describe($schema, $descriptions);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, string>  $descriptions
     * @return array<string, mixed>
     */
    private function describe(array $schema, array $descriptions): array
    {
        foreach ($descriptions as $name => $description) {
            if (isset($schema['properties'][$name]) && ! isset($schema['properties'][$name]['description'])) {
                $schema['properties'][$name]['description'] = $description;
            }
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function order(array $op): array
    {
        $keys = ['operationId', 'tags', 'summary', 'description', 'parameters', 'requestBody', 'responses', 'security'];

        $ordered = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $op)) {
                $ordered[$key] = $op[$key];
            }
        }

        return $ordered + $op;
    }

    /** In the style of the hand-written ids: putAgencyServicesByService. */
    private function operationId(string $method, string $path): string
    {
        $words = array_map(function (string $segment) {
            $by = str_starts_with($segment, '{');
            $name = str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', trim($segment, '{}'))));

            return ($by ? 'By' : '').$name;
        }, array_filter(explode('/', $path)));

        return $method.implode('', $words);
    }

    /**
     * OpenAPI 3.1 has no `nullable`: `type: X, nullable: true` becomes `type: [X, "null"]`.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private function normalise(array $node): array
    {
        if (($node['nullable'] ?? null) === true && isset($node['type'])) {
            $types = (array) $node['type'];
            if (! in_array('null', $types, true)) {
                $types[] = 'null';
            }
            $node['type'] = $types;
        }
        if (array_key_exists('nullable', $node) && isset($node['type'])) {
            unset($node['nullable']);
        }
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $this->normalise($value);
            }
        }

        return $node;
    }

    /**
     * json_decode(..., true) turns `{}` into `[]`. Schemas must stay objects, so empty arrays
     * are written back as `{}` where OpenAPI expects a schema or a map.
     *
     * @param  array<array-key, mixed>  $node
     */
    private function objects(array $node, ?string $parentKey = null): mixed
    {
        $schemaKeys = ['schema', 'items', 'properties', 'additionalProperties', 'not', 'contains', 'propertyNames', 'content', 'responses', 'paths', 'components', 'schemas'];
        if ($node === []) {
            return ($parentKey === 'properties' || in_array($parentKey, $schemaKeys, true)) ? new \stdClass : [];
        }
        $out = [];
        foreach ($node as $key => $value) {
            // The keys under `properties` are property names: each value is a schema.
            $childKey = $parentKey === 'properties' ? 'properties' : (is_string($key) ? $key : $parentKey);
            if ($parentKey === 'properties' && is_array($value) && $value === []) {
                $out[$key] = new \stdClass;

                continue;
            }
            $out[$key] = is_array($value) ? $this->objects($value, $parentKey === 'properties' ? null : $childKey) : $value;
        }

        return $out;
    }

    /** Path with parameter names removed, so /a/{id} and /a/{booking} match. */
    private function shape(string $path): string
    {
        return (string) preg_replace('/\{[^}]+\}/', '{}', $path);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $doc */
    private function encode(array $doc): string
    {
        $json = json_encode($this->objects($this->normalise($doc)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Two-space indent, as before (JSON strings hold no raw line breaks, so this only touches indentation).
        return preg_replace_callback('/^( +)/m', fn (array $m) => str_repeat(' ', intdiv(strlen($m[1]), 2)), $json)."\n";
    }
}
