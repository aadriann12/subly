<?php

declare(strict_types=1);

namespace App\State;

use App\ApiResource\BudgetResource;
use App\ApiResource\PaymentMethodResource;
use App\ApiResource\PaymentResource;
use App\ApiResource\SavingsDecisionResource;
use App\ApiResource\SettingsResource;
use App\ApiResource\SubscriptionResource;
use App\Domain\Exception\DomainForbiddenException;
use App\Security\AuthenticatedUser;
use Symfony\Bundle\SecurityBundle\Security;

final class ResourceHydrator
{
    public static function requireUser(Security $security): AuthenticatedUser
    {
        $user = $security->getUser();
        if (!$user instanceof AuthenticatedUser || $user->suspended) {
            throw new DomainForbiddenException('Autenticación requerida.');
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function toSubscriptionResource(array $data): SubscriptionResource
    {
        $r = new SubscriptionResource();
        $r->id = strtolower((string) ($data['id'] ?? ''));
        $r->name = (string) ($data['name'] ?? '');
        $r->price = (string) ($data['price'] ?? '0');
        $r->currency = (string) ($data['currency'] ?? 'EUR');
        $r->period = (string) ($data['period'] ?? 'monthly');
        $r->state = (string) ($data['state'] ?? 'active');
        $r->start = (string) ($data['start'] ?? '');
        $r->next = (string) ($data['next'] ?? '');
        $r->end = (string) ($data['end'] ?? '');
        $r->deadline = (string) ($data['deadline'] ?? '');
        $r->trial = (string) ($data['trial'] ?? '');
        $r->category = (string) ($data['category'] ?? 'Otros');
        $r->provider = (string) ($data['provider'] ?? '');
        $r->tax = (string) ($data['tax'] ?? '0');
        $r->discount = (string) ($data['discount'] ?? '0');
        $r->until = (string) ($data['until'] ?? '');
        $r->interval = (int) ($data['interval'] ?? 1);
        $r->auto = (bool) ($data['auto'] ?? true);
        $r->archived = (bool) ($data['archived'] ?? false);
        $r->method = (string) ($data['method'] ?? '');
        $r->account = (string) ($data['account'] ?? '');
        $r->plan = (string) ($data['plan'] ?? '');
        $r->notes = (string) ($data['notes'] ?? '');
        $r->description = (string) ($data['description'] ?? '');
        $r->tags = (string) ($data['tags'] ?? '');
        $r->people = (string) ($data['people'] ?? '');
        $r->usage = (string) ($data['usage'] ?? 'unknown');
        $r->rating = (int) ($data['rating'] ?? 0);
        $r->url = (string) ($data['url'] ?? '');
        $r->days = (string) ($data['days'] ?? '');
        $r->annual = (string) ($data['annual'] ?? '');
        $r->shareable = (bool) ($data['shareable'] ?? false);
        $r->individual = (string) ($data['individual'] ?? '');

        return $r;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromSubscriptionResource(SubscriptionResource $r): array
    {
        return [
            'id' => strtolower($r->id),
            'name' => trim($r->name),
            'price' => $r->price,
            'currency' => $r->currency,
            'period' => $r->period,
            'state' => $r->state,
            'start' => $r->start,
            'next' => $r->next,
            'end' => $r->end,
            'deadline' => $r->deadline,
            'trial' => $r->trial,
            'category' => trim($r->category) ?: 'Otros',
            'provider' => trim($r->provider),
            'tax' => $r->tax,
            'discount' => $r->discount,
            'until' => $r->until,
            'interval' => $r->interval,
            'auto' => $r->auto,
            'archived' => $r->archived,
            'method' => trim($r->method),
            'account' => trim($r->account),
            'plan' => trim($r->plan),
            'notes' => trim($r->notes),
            'description' => trim($r->description),
            'tags' => trim($r->tags),
            'people' => trim($r->people),
            'usage' => $r->usage,
            'rating' => $r->rating,
            'url' => trim($r->url),
            'days' => $r->days,
            'annual' => $r->annual,
            'shareable' => $r->shareable,
            'individual' => $r->individual,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function toPaymentResource(array $data): PaymentResource
    {
        $r = new PaymentResource();
        $r->id = strtolower((string) ($data['id'] ?? ''));
        $r->sub = strtolower((string) ($data['sub'] ?? ''));
        $r->kind = (string) ($data['kind'] ?? 'paid');
        $r->due = (string) ($data['due'] ?? '');
        $r->date = (string) ($data['date'] ?? '');
        $r->amount = (string) ($data['amount'] ?? '0');
        $r->currency = (string) ($data['currency'] ?? 'EUR');
        /** @var array<string, string> $rates */
        $rates = \is_array($data['rates'] ?? null) ? array_map('strval', $data['rates']) : ['EUR' => '1'];
        $r->rates = $rates;
        $r->rateDate = (string) ($data['rateDate'] ?? '');
        $r->method = (string) ($data['method'] ?? '');
        $r->provider = (string) ($data['provider'] ?? '');
        $r->category = (string) ($data['category'] ?? '');

        return $r;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function toPaymentMethodResource(array $data): PaymentMethodResource
    {
        $r = new PaymentMethodResource();
        $r->id = strtolower((string) ($data['id'] ?? ''));
        $r->name = (string) ($data['name'] ?? '');
        $r->type = (string) ($data['type'] ?? '');
        $r->bank = (string) ($data['bank'] ?? '');
        $r->last = (string) ($data['last'] ?? '');
        $r->expiry = (string) ($data['expiry'] ?? '');
        $r->color = (string) ($data['color'] ?? '#10b981');

        return $r;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function toBudgetResource(array $data): BudgetResource
    {
        $r = new BudgetResource();
        $r->id = strtolower((string) ($data['id'] ?? ''));
        $r->category = (string) ($data['category'] ?? '');
        $r->amount = (string) ($data['amount'] ?? '0');
        $r->date = (string) ($data['date'] ?? '');

        return $r;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function toSavingsDecisionResource(array $data): SavingsDecisionResource
    {
        $r = new SavingsDecisionResource();
        $r->id = strtolower((string) ($data['id'] ?? ''));
        $r->key = (string) ($data['key'] ?? '');
        $r->until = (string) ($data['until'] ?? '');
        $r->action = (string) ($data['action'] ?? 'later');

        return $r;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function toSettingsResource(array $data): SettingsResource
    {
        $r = new SettingsResource();
        $r->name = (string) ($data['name'] ?? '');
        $r->country = (string) ($data['country'] ?? 'España');
        $r->lang = (string) ($data['lang'] ?? 'es');
        $r->currency = (string) ($data['currency'] ?? 'EUR');
        $r->zone = (string) ($data['zone'] ?? 'Europe/Madrid');
        $r->theme = (string) ($data['theme'] ?? 'system');
        $r->first = (string) ($data['first'] ?? '1');
        $r->format = (string) ($data['format'] ?? 'local');
        $r->budget = (string) ($data['budget'] ?? '0');
        $r->yearly = (string) ($data['yearly'] ?? '0');
        $r->goal = (string) ($data['goal'] ?? '0');
        $r->reduce = (string) ($data['reduce'] ?? '0');
        $r->categories = (string) ($data['categories'] ?? '');
        $r->tags = (string) ($data['tags'] ?? '');
        $r->done = (bool) ($data['done'] ?? false);
        $r->email = (bool) ($data['email'] ?? false);
        $r->push = (bool) ($data['push'] ?? false);
        $r->weekly = (bool) ($data['weekly'] ?? false);
        $r->monthly = (bool) ($data['monthly'] ?? false);
        $r->days = (string) ($data['days'] ?? '0,1,3');
        $r->thresholds = (string) ($data['thresholds'] ?? '50,75,90,100');
        /** @var list<string> $modules */
        $modules = \is_array($data['modules'] ?? null) ? array_values(array_map('strval', $data['modules'])) : [];
        $r->modules = $modules;
        /** @var array<string, string> $manual */
        $manual = \is_array($data['manual'] ?? null) ? array_map('strval', $data['manual']) : ['EUR' => '1'];
        $r->manual = $manual;
        $r->rateDate = (string) ($data['rateDate'] ?? '');

        return $r;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromSettingsResource(SettingsResource $r): array
    {
        return [
            'name' => trim($r->name),
            'country' => trim($r->country),
            'lang' => $r->lang,
            'currency' => $r->currency,
            'zone' => trim($r->zone),
            'theme' => $r->theme,
            'first' => $r->first,
            'format' => $r->format,
            'budget' => $r->budget,
            'yearly' => $r->yearly,
            'goal' => $r->goal,
            'reduce' => $r->reduce,
            'categories' => trim($r->categories),
            'tags' => trim($r->tags),
            'done' => $r->done,
            'email' => $r->email,
            'push' => $r->push,
            'weekly' => $r->weekly,
            'monthly' => $r->monthly,
            'days' => $r->days,
            'thresholds' => $r->thresholds,
            'modules' => $r->modules,
            'manual' => $r->manual,
            'rateDate' => $r->rateDate,
        ];
    }
}
