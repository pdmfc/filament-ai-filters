<?php

declare(strict_types=1);

use Pdmfc\FilamentAiFilters\Tests\Fixtures\Customer;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Order;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Status;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Tag;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\User;

it('applies every operator of the query builder', function (array $condition, array $match, array $other): void {
    $expected = Order::fake($match);
    $unexpected = Order::fake($other);

    askFor([$condition])
        ->assertHasNoActionErrors()
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
})->with([
    'text contains' => [condition('rules.notes', 'contains', 'fragile'), ['notes' => 'Very fragile box'], ['notes' => 'Sturdy box']],
    'text does not contain' => [condition('rules.notes', 'contains.inverse', 'fragile'), ['notes' => 'Sturdy box'], ['notes' => 'Very fragile box']],
    'text starts with' => [condition('rules.reference', 'startsWith', 'EU-'), ['reference' => 'EU-1'], ['reference' => '1-EU-']],
    'text ends with' => [condition('rules.reference', 'endsWith', '-B'), ['reference' => '1-B'], ['reference' => '-B1']],
    'text equals' => [condition('rules.reference', 'equals', 'EU-1'), ['reference' => 'EU-1'], ['reference' => 'EU-10']],
    'text is filled' => [condition('rules.notes', 'isFilled'), ['notes' => 'Something'], ['notes' => null]],
    'text is blank' => [condition('rules.notes', 'isFilled.inverse'), ['notes' => null], ['notes' => 'Something']],
    'number at least' => [condition('rules.total', 'isMin', 100), ['total' => 100], ['total' => 99.99]],
    'number at least, as the model calls it' => [condition('rules.total', 'atLeast', 100), ['total' => 100], ['total' => 99.99]],
    'number less than' => [condition('rules.total', 'isMin.inverse', 100), ['total' => 99.99], ['total' => 100]],
    'number less than, as the model calls it' => [condition('rules.total', 'lessThan', 100), ['total' => 99.99], ['total' => 100]],
    'number at most' => [condition('rules.total', 'isMax', 100), ['total' => 100], ['total' => 100.01]],
    'number at most, as the model calls it' => [condition('rules.total', 'atMost', 100), ['total' => 100], ['total' => 100.01]],
    'number more than' => [condition('rules.total', 'isMax.inverse', 100), ['total' => 100.01], ['total' => 100]],
    'number more than, as the model calls it' => [condition('rules.total', 'moreThan', 100), ['total' => 100.01], ['total' => 100]],
    'number equals' => [condition('rules.items', 'equals', 3), ['items' => 3], ['items' => 4]],
    'number zero' => [condition('rules.total', 'equals', 0), ['total' => 0], ['total' => 1]],
    'number as text' => [condition('rules.total', 'equals', '12.5'), ['total' => 12.5], ['total' => 12]],
    'boolean true' => [condition('rules.is_gift', 'isTrue'), ['is_gift' => true], ['is_gift' => false]],
    'boolean false' => [condition('rules.is_gift', 'isTrue.inverse'), ['is_gift' => false], ['is_gift' => true]],
    'date on or after' => [condition('rules.ordered_on', 'isAfter', '2026-05-10'), ['ordered_on' => '2026-05-10'], ['ordered_on' => '2026-05-09']],
    'date on or after, as the model calls it' => [condition('rules.ordered_on', 'onOrAfter', '2026-05-10'), ['ordered_on' => '2026-05-10'], ['ordered_on' => '2026-05-09']],
    'date before' => [condition('rules.ordered_on', 'isAfter.inverse', '2026-05-10'), ['ordered_on' => '2026-05-09'], ['ordered_on' => '2026-05-10']],
    'date before, as the model calls it' => [condition('rules.ordered_on', 'before', '2026-05-10'), ['ordered_on' => '2026-05-09'], ['ordered_on' => '2026-05-10']],
    'date on or before' => [condition('rules.ordered_on', 'isBefore', '2026-05-10'), ['ordered_on' => '2026-05-10'], ['ordered_on' => '2026-05-11']],
    'date on or before, as the model calls it' => [condition('rules.ordered_on', 'onOrBefore', '2026-05-10'), ['ordered_on' => '2026-05-10'], ['ordered_on' => '2026-05-11']],
    'date after' => [condition('rules.ordered_on', 'isBefore.inverse', '2026-05-10'), ['ordered_on' => '2026-05-11'], ['ordered_on' => '2026-05-10']],
    'date after, as the model calls it' => [condition('rules.ordered_on', 'after', '2026-05-10'), ['ordered_on' => '2026-05-11'], ['ordered_on' => '2026-05-10']],
    'date on' => [condition('rules.ordered_on', 'isDate', '2026-05-10'), ['ordered_on' => '2026-05-10'], ['ordered_on' => '2026-05-11']],
    'date in month' => [condition('rules.ordered_on', 'isMonth', 5), ['ordered_on' => '2025-05-01'], ['ordered_on' => '2025-06-01']],
    'date in year' => [condition('rules.ordered_on', 'isYear', 2025), ['ordered_on' => '2025-05-01'], ['ordered_on' => '2026-05-01']],
    'time until the end of the day' => [condition('rules.shipped_at', 'isBefore', '2026-05-10'), ['shipped_at' => '2026-05-10 18:30:00'], ['shipped_at' => '2026-05-11 00:00:00']],
    'time after the end of the day' => [condition('rules.shipped_at', 'isBefore.inverse', '2026-05-10'), ['shipped_at' => '2026-05-11 00:00:00'], ['shipped_at' => '2026-05-10 18:30:00']],
    'time from the start of the day' => [condition('rules.shipped_at', 'isAfter', '2026-05-10'), ['shipped_at' => '2026-05-10 00:00:00'], ['shipped_at' => '2026-05-09 23:59:59']],
    'select by key' => [condition('rules.status', 'is', 'shipped'), ['status' => Status::Shipped], ['status' => Status::Draft]],
    'select by label' => [condition('rules.status', 'is', 'on its WAY'), ['status' => Status::Shipped], ['status' => Status::Draft]],
    'select is not' => [condition('rules.status', 'is.inverse', 'shipped'), ['status' => Status::Draft], ['status' => Status::Shipped]],
    'select many' => [condition('rules.channel', 'is', ['phone']), ['channel' => 'phone'], ['channel' => 'web']],
]);

it('applies the filters that stand on their own', function (array $condition, array $match, array $other): void {
    $expected = Order::fake($match);
    $unexpected = Order::fake($other);

    askFor([$condition])
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
})->with([
    'select' => [condition('channel', 'is', 'phone'), ['channel' => 'phone'], ['channel' => 'web']],
    'select with many values' => [condition('status', 'is', ['shipped', 'cancelled']), ['status' => Status::Cancelled], ['status' => Status::Draft]],
    'ternary, yes' => [condition('is_paid', 'is', '1'), ['is_paid' => true], ['is_paid' => false]],
    'ternary, no' => [condition('is_paid', 'is', 0), ['is_paid' => false], ['is_paid' => true]],
    'ternary, by label' => [condition('is_paid', 'is', 'No'), ['is_paid' => false], ['is_paid' => true]],
    'trashed' => [condition('trashed', 'is', 'Only deleted records'), ['deleted_at' => '2026-05-10'], ['deleted_at' => null]],
    'toggle' => [condition('gifts', 'isActive'), ['is_gift' => true], ['is_gift' => false]],
]);

it('finds related records by name', function (string $field): void {
    $expected = Order::fake(['customer_id' => Customer::query()->create(['name' => 'Harbour Books'])->getKey()]);
    $unexpected = Order::fake(['customer_id' => Customer::query()->create(['name' => 'Hill Bikes'])->getKey()]);

    askFor([condition($field, $field === 'customer' ? 'is' : 'isRelatedTo', 'harbour')])
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
})->with(['customer', 'rules.customer']);

it('prefers the exact name over those that contain it', function (): void {
    $expected = Order::fake(['customer_id' => Customer::query()->create(['name' => 'Acme'])->getKey()]);
    $unexpected = Order::fake(['customer_id' => Customer::query()->create(['name' => 'Acme Holdings'])->getKey()]);

    askFor([condition('rules.customer', 'isRelatedTo', 'acme')])
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
});

it('takes every match when the filter accepts many', function (): void {
    [$urgent, $veryUrgent, $calm] = collect(['Urgent', 'Very urgent', 'Calm'])->map(function (string $name): Order {
        $order = Order::fake();
        $order->tags()->attach(Tag::query()->create(['name' => $name]));

        return $order;
    });

    askFor([condition('rules.tags', 'isRelatedTo', ['very urg', 'urgent'])])
        ->assertCanSeeTableRecords([$urgent, $veryUrgent])
        ->assertCanNotSeeTableRecords([$calm]);
});

it('counts related records', function (string $operator): void {
    $tagged = Order::fake();
    $tagged->tags()->attach([Tag::query()->create(['name' => 'A'])->getKey(), Tag::query()->create(['name' => 'B'])->getKey()]);
    $untagged = Order::fake();

    askFor([condition('rules.tags', $operator, 2)])
        ->assertCanSeeTableRecords([$tagged])
        ->assertCanNotSeeTableRecords([$untagged]);
})->with(['hasMin', 'atLeast']);

it('resolves the current user in the application', function (): void {
    $user = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $mine = Order::fake(['user_id' => $user->getKey()]);
    $notMine = Order::fake();

    $this->actingAs($user);

    askFor([condition('rules.user', 'isRelatedTo', '@me')])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$notMine]);
});

it('requires every condition to be met', function (): void {
    $expected = Order::fake(['total' => 300, 'ordered_on' => '2026-05-15', 'channel' => 'phone']);
    $unexpected = [
        Order::fake(['total' => 300, 'ordered_on' => '2026-06-01', 'channel' => 'phone']),
        Order::fake(['total' => 300, 'ordered_on' => '2026-05-15', 'channel' => 'web']),
        Order::fake(['total' => 200, 'ordered_on' => '2026-05-15', 'channel' => 'phone']),
    ];

    askFor([
        condition('rules.total', 'isMin', 250),
        condition('rules.ordered_on', 'isAfter', '2026-05-01'),
        condition('rules.ordered_on', 'isBefore', '2026-05-31'),
        condition('channel', 'is', 'phone'),
    ])
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords($unexpected);
});

it('applies alternatives, alone or in groups', function (): void {
    $gift = Order::fake(['is_gift' => true]);
    $inJune = Order::fake(['ordered_on' => '2026-06-15']);
    $neither = [Order::fake(['ordered_on' => '2026-07-15']), Order::fake(['ordered_on' => '2026-05-15'])];

    askFor([['any' => [
        condition('rules.is_gift', 'isTrue'),
        [condition('rules.ordered_on', 'isAfter', '2026-06-01'), condition('rules.ordered_on', 'isBefore', '2026-06-30')],
    ]]])
        ->assertCanSeeTableRecords([$gift, $inJune])
        ->assertCanNotSeeTableRecords($neither);
});

it('keeps a time only where times are compared', function (string $field, string $date): void {
    $rules = askFor([condition($field, 'onOrBefore', '2026-05-31')])->get('tableFilters.rules.rules');

    expect(collect($rules)->sole()['data']['settings']['date'])->toBe($date);
})->with([
    'date' => ['rules.ordered_on', '2026-05-31'],
    'date and time' => ['rules.shipped_at', '2026-05-31 23:59:59'],
]);

it('counts related records from one, as the query builder does', function (int $count, string $outcome): void {
    askFor([condition('rules.tags', 'equals', $count)])->assertNotified(__("filament-ai-filters::action.{$outcome}.title"));
})->with([[0, 'nothing'], [1, 'applied']]);
