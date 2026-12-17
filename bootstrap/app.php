<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['motocare.role' => \App\Http\Middleware\RequireRole::class, 'motocare.docs' => \App\Http\Middleware\DocsAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response) {
            if (!request()->is('api/*') || $response->getStatusCode() < 400) return $response;
            $status = $response->getStatusCode();
            $body = json_decode($response->getContent(), true) ?: [];
            $message = $status >= 500 ? 'Internal server error.' : ($body['message'] ?? 'Request failed.');
            $result = response()->json(['success'=>false,'message'=>$message,'errors'=>$body['errors'] ?? (object) []], $status);
            if ($response->headers->has('Retry-After')) $result->headers->set('Retry-After', $response->headers->get('Retry-After'));
            return $result;
        });
    })->create();
