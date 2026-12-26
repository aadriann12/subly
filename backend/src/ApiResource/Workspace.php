<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\{ApiResource,Get,Post,Delete};
use App\State\{Queries,Commands};

#[ApiResource(operations: [
    new Get(uriTemplate:'/session', description:'Verified Supabase account and role', provider:Queries::class),
    new Get(uriTemplate:'/data', description:'Private ledger. ?admin adds management projections for administrators.', provider:Queries::class),
    new Post(uriTemplate:'/data', status:200, input:Command::class, read:false, deserialize:false, validate:false, processor:Commands::class),
    new Get(uriTemplate:'/fx', description:'ECB reference rates for ?date=YYYY-MM-DD', provider:Queries::class),
    new Get(uriTemplate:'/file', description:'Private download by ?id', provider:Queries::class),
    new Post(uriTemplate:'/file', status:200, description:'Raw image or PDF. Requires id, sub and optional logo.', read:false, deserialize:false, validate:false, processor:Commands::class),
    new Delete(uriTemplate:'/file', status:200, description:'Remove owned attachment by id', read:false, processor:Commands::class),
    new Get(uriTemplate:'/cron', description:'Daily job, scheduler bearer only', provider:Queries::class),
])]
final class Workspace
{
    public array $settings;
    public array $subscriptions;
    public array $payments;
    public array $subscription_events;
    public array $budgets;
    public array $payment_methods;
    public array $savings_recommendations;
    public int $revision;
    public string $uid;
    public bool $admin;
    public string $plan;
}
