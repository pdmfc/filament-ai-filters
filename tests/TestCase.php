<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Pdmfc\FilamentAiFilters\AiFiltersServiceProvider;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\AdminPanelProvider;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected $enablesPackageDiscoveries = true;

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_archived')->default(false);
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id');
            $table->foreignId('user_id')->nullable();
            $table->string('reference');
            $table->string('status');
            $table->string('channel')->default('web');
            $table->decimal('total');
            $table->unsignedInteger('items')->default(1);
            $table->boolean('is_paid')->default(false);
            $table->boolean('is_gift')->default(false);
            $table->text('notes')->nullable();
            $table->date('ordered_on');
            $table->dateTime('shipped_at')->nullable();
            $table->softDeletes();
        });

        Schema::create('order_tag', function (Blueprint $table): void {
            $table->foreignId('order_id');
            $table->foreignId('tag_id');
        });
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            AiFiltersServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        OrdersTable::$configureUsing = null;
    }
}
