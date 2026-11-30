<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * INT04: docs/openapi.yaml documents exactly the API routes that exist,
 * so the documentation cannot silently drift from the implementation.
 */
class OpenApiContractTest extends TestCase
{
    private function spec(): array
    {
        return Yaml::parseFile(base_path('../docs/openapi.yaml'));
    }

    private function implementedOperations(): array
    {
        $operations = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $path = '/'.substr($route->uri(), strlen('api/'));

            foreach ($route->methods() as $method) {
                if (! in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    $operations[] = strtolower($method).' '.$path;
                }
            }
        }

        sort($operations);

        return $operations;
    }

    private function documentedOperations(): array
    {
        $operations = [];

        foreach ($this->spec()['paths'] as $path => $item) {
            foreach (array_keys($item) as $method) {
                if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $operations[] = "$method $path";
                }
            }
        }

        sort($operations);

        return $operations;
    }

    public function test_int04_openapi_is_valid_yaml_with_version_3(): void
    {
        $this->assertStringStartsWith('3.', $this->spec()['openapi']);
    }

    public function test_int04_every_implemented_route_is_documented_and_vice_versa(): void
    {
        $this->assertSame($this->implementedOperations(), $this->documentedOperations());
    }

    public function test_int04_every_protected_operation_documents_401(): void
    {
        foreach ($this->spec()['paths'] as $path => $item) {
            foreach ($item as $method => $operation) {
                if (! is_array($operation) || ! isset($operation['responses'])) {
                    continue;
                }

                $public = ($operation['security'] ?? null) === [];
                $responses = array_map('strval', array_keys($operation['responses']));

                if (! $public && ! in_array('401', $responses, true) && ! in_array('403', $responses, true)) {
                    $this->fail("$method $path is protected but documents neither 401 nor 403.");
                }
            }
        }

        $this->assertTrue(true);
    }
}
