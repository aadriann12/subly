<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Command;
use App\Service\{Ledger,Problem,Receipts,Supabase};
use Symfony\Component\HttpFoundation\{JsonResponse,Response};

final readonly class Commands implements ProcessorInterface
{
    public function __construct(private Supabase $auth, private Ledger $ledger, private Receipts $files)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        $request = $context['request'];
        $user = $this->auth->verify($request);
        if ($operation->getUriTemplate() === '/file') {
            return $this->files->handle($request, $user);
        }
        $command = Command::parse($request->getContent());
        if (in_array($command->op, ['logout','others'], true)) {
            $scope = $command->op === 'others' ? 'others' : 'local';
            $this->auth->call('POST', '/auth/v1/logout?scope='.$scope, [], $user->token);
            return new JsonResponse((object)[]);
        }
        if ($command->op === 'erase') {
            if (($command->payload['confirm'] ?? null) !== 'DELETE') {
                throw new Problem(400);
            }
            $this->auth->erase($user);
            return new JsonResponse((object)[]);
        }
        return new JsonResponse((object)$this->ledger->execute($user, $command));
    }
}
