<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\AccountEraseProcessor;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'AccountErase',
    operations: [
        new Post(
            uriTemplate: '/v1/account/erase',
            uriVariables: [],
            openapi: new Operation(tags: ['Cuenta'], summary: 'Elimina la cuenta y sus adjuntos privados (requiere confirm="DELETE")'),
            processor: AccountEraseProcessor::class,
        ),
    ],
)]
final class AccountEraseCommand
{
    #[Assert\NotBlank]
    #[Assert\IdenticalTo(value: 'DELETE')]
    public string $confirm = '';
}
