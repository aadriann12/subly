<?php

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';
ini_set('display_errors', '0');
$kernel = new Kernel('prod', false);
$request = Request::createFromGlobals();
try {
    $response = $kernel->handle($request, catch: false);
} catch (Throwable $e) {
    $status = App\Service\Problem::status($e);
    $response = new Symfony\Component\HttpFoundation\JsonResponse(['status' => $status], $status);
}
$response->headers->set('Cache-Control', 'private, no-store');
$response->headers->set('X-Content-Type-Options', 'nosniff');
$response->headers->set('X-Frame-Options', 'DENY');
$response->headers->set('Referrer-Policy', 'no-referrer');
$response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
$response->send();
$kernel->terminate($request, $response);
