<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Service\{Ledger,Problem,Rates,Receipts,Reminders,Supabase};
use Symfony\Component\HttpFoundation\{JsonResponse,Response};

final readonly class Queries implements ProviderInterface
{
    public function __construct(
        private Supabase $auth,
        private Ledger $ledger,
        private Rates $rates,
        private Receipts $files,
        private Reminders $jobs
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        $request = $context['request'];
        $path = $operation->getUriTemplate();
        if ($path === '/cron') {
            $key = getenv('CRON_SECRET');
            if (!$key || !hash_equals('Bearer '.$key, $request->headers->get('authorization', '')) || !$request->isMethod('GET')) {
                throw new Problem(403);
            }
            return new JsonResponse($this->jobs->run());
        }
        $account = $this->auth->verify($request);
        return match ($path) {
            '/session' => new JsonResponse(['uid' => $account->uid,'admin' => $account->admin]),
            '/data' => new JsonResponse($this->ledger->read($account, $request->query->has('admin'))),
            '/fx' => new JsonResponse($this->rates->get($request->query->get('date'))),
            '/file' => $this->files->handle($request, $account),
            default => throw new Problem(404),
        };
    }
}
