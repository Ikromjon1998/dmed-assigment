<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * "METHOD /path" for every operation in the OpenAPI file.
 *
 * The file has a fixed two-level layout under `paths:`, so two patterns are
 * enough and the project does not need a YAML parser just for this check.
 *
 * @return list<string>
 */
function documentedOperations(): array
{
    $operations = [];
    $path = null;

    foreach (file(base_path('docs/openapi.yaml'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('#^  (/\S+):$#', $line, $match)) {
            $path = $match[1];
        } elseif ($path !== null && preg_match('#^    (get|post|put|patch|delete):$#', $line, $match)) {
            $operations[] = strtoupper($match[1]).' '.$path;
        } elseif (preg_match('#^\S#', $line) && ! str_starts_with($line, 'paths:')) {
            $path = null;
        }
    }

    sort($operations);

    return $operations;
}

it('serves the documentation page and the specification', function (): void {
    $this->get('/')->assertRedirect('/docs');
    $this->get('/docs')->assertOk()->assertSee('swagger-ui');
    $this->get('/openapi.yaml')->assertOk()->assertHeader('Content-Type', 'application/yaml');
});

it('documents every API route and nothing else', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/'))
        ->flatMap(fn (RoutingRoute $route) => collect($route->methods())
            ->reject(fn (string $method): bool => $method === 'HEAD')
            ->map(fn (string $method) => $method.' /'.preg_replace('/\{\w+\}/', '{id}', $route->uri())))
        ->sort()
        ->values()
        ->all();

    expect(documentedOperations())->toBe($routes);
});
