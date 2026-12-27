<?php

namespace App\ApiResource;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\{Parameter,RequestBody,Response,SecurityScheme};
use ApiPlatform\OpenApi\OpenApi;
use ArrayObject;

final readonly class Contract implements OpenApiFactoryInterface
{
    public function __construct(private OpenApiFactoryInterface $inner)
    {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $api = ($this->inner)($context);
        $auth = new ArrayObject([
            'PasswordSession' => new SecurityScheme(type:'http', scheme:'bearer', bearerFormat:'Supabase JWT'),
            'Scheduler' => new SecurityScheme(type:'http', scheme:'bearer')
        ]);
        $api = $api->withComponents($api->getComponents()->withSecuritySchemes($auth));
        foreach ($api->getPaths()->getPaths() as $path => $item) {
            foreach (['Get','Post','Delete'] as $verb) {
                $op = $item->{'get'.$verb}();
                if (!$op) {
                    continue;
                }
                $params = [];
                if ($verb !== 'Get') {
                    $params[] = new Parameter('Origin', 'header', required:true, schema:['type' => 'string','format' => 'uri']);
                }
                if ($path === '/fx') {
                    $params[] = new Parameter('date', 'query', schema:['type' => 'string','format' => 'date']);
                }
                if ($path === '/data' && $verb === 'Get') {
                    $params[] = new Parameter('admin', 'query', 'Presence requires admin privileges', schema:['type' => 'string']);
                }
                if ($path === '/file') {
                    $params[] = new Parameter('id', 'query', required:true, schema:['type' => 'string','format' => 'uuid']);
                    if ($verb === 'Post') {
                        $params[] = new Parameter('sub', 'query', required:true, schema:['type' => 'string','format' => 'uuid']);
                        $params[] = new Parameter('logo', 'query', 'Presence indicates a logo', schema:['type' => 'string']);
                    }
                }
                $binary = ['application/octet-stream' => ['schema' => ['type' => 'string','format' => 'binary']]];
                $body = null;
                if ($verb === 'Post') {
                    $command = ['type' => 'object','required' => ['op','revision'],'properties' => [
                        'op' => ['type' => 'string','enum' => Command::OPS],'revision' => ['type' => 'integer','minimum' => 0],
                        'item' => ['type' => 'object'],'items' => ['type' => 'array','items' => ['type' => 'object']],
                        'ids' => ['type' => 'array','items' => ['type' => 'string','format' => 'uuid']],
                        'id' => ['type' => 'string','format' => 'uuid'],'action' => ['type' => 'string'],'confirm' => ['type' => 'string'],
                    ]];
                    $body = new RequestBody(content:new ArrayObject($path === '/file' ? $binary : ['application/json' => ['schema' => $command]]), required:true);
                }
                $schema = match ($path.$verb) {
                    '/dataGet' => ['$ref' => '#/components/schemas/Workspace'],
                    '/sessionGet' => ['type' => 'object','properties' => ['uid' => ['type' => 'string','format' => 'uuid'],'admin' => ['type' => 'boolean']]],
                    '/fxGet' => ['type' => 'object','properties' => ['day' => ['type' => 'string'],'rates' => ['type' => 'object']]],
                    '/cronGet' => ['type' => 'object','properties' => ['errors' => ['type' => 'integer']]],
                    default => ['type' => 'object','properties' => ['token' => ['type' => 'string']]]
                };
                $content = $path === '/file' && $verb === 'Get' ? ['image/png' => current($binary),'application/pdf' => current($binary)] : ['application/json' => ['schema' => $schema]];
                $responses = [200 => new Response('OK', new ArrayObject($content))];
                foreach ([400 => 'Invalid input',401 => 'Invalid session',403 => 'Forbidden',409 => 'Conflict',413 => 'Too large',429 => 'Throttled',503 => 'Unavailable'] as $code => $msg) {
                    $responses[$code] = new Response($msg);
                }
                $security = $path === '/cron' ? 'Scheduler' : 'PasswordSession';
                $item = $item->{'with'.$verb}($op->withParameters($params)->withSecurity([[$security => []]])->withRequestBody($body)->withResponses($responses));
            }
            $api->getPaths()->addPath($path,$item);
        }
        return $api;
    }
}
