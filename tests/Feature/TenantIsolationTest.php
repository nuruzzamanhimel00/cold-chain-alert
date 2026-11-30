<?php

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

/** A minimal tenant-owned model, used to test the isolation rules on their own. */
class TenantRecord extends Model
{
    use BelongsToTenant;

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('tenant_records', function (Blueprint $table) {
        $table->id();
        $table->foreignId('tenant_id');
    });

    Route::middleware(['api', 'auth:sanctum', 'tenant'])
        ->get('api/_test/records/{record}', fn (TenantRecord $record) => ['id' => $record->id]);
});

describe('X-Tenant-ID header', function () {
    it('returns 400 when the header is missing', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('api.me'))
            ->assertBadRequest()
            ->assertJsonPath('message', 'The X-Tenant-ID header is required.');
    });

    it('returns 404 for a tenant the user does not belong to', function (Closure $tenantId) {
        Sanctum::actingAs(User::factory()->create());

        $this->withHeader('X-Tenant-ID', $tenantId())
            ->getJson(route('api.me'))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    })->with([
        'another existing tenant' => [fn () => (string) Tenant::factory()->create()->id],
        'an unknown tenant' => [fn () => '999999'],
        'a non-numeric value' => [fn () => 'abc'],
    ]);

    it('does not leave the tenant set after the request', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->withHeader('X-Tenant-ID', (string) $user->tenant_id)
            ->getJson(route('api.me'))
            ->assertOk();

        expect(Context::hasHidden('tenant_id'))->toBeFalse();
    });
});

describe('tenant-owned models', function () {
    it('assigns new rows to the current tenant and hides rows of other tenants', function () {
        [$first, $second] = Tenant::factory()->count(2)->create();

        $record = Tenant::runAs($first->id, fn () => TenantRecord::create());
        Tenant::runAs($second->id, fn () => TenantRecord::create());

        expect($record->tenant_id)->toBe($first->id);

        Tenant::runAs($first->id, function () use ($record) {
            expect(TenantRecord::pluck('id')->all())->toBe([$record->id]);
        });
    });

    it('refuses to query without a tenant', function () {
        TenantRecord::count();
    })->throws(LogicException::class, 'No tenant context is set.');

    it('returns 404 when route binding targets another tenant', function () {
        $user = User::factory()->create();
        $own = Tenant::runAs($user->tenant_id, fn () => TenantRecord::create());
        $foreign = Tenant::runAs(Tenant::factory()->create()->id, fn () => TenantRecord::create());
        Sanctum::actingAs($user);
        $this->withHeader('X-Tenant-ID', (string) $user->tenant_id);

        $this->getJson("api/_test/records/{$own->id}")->assertOk();

        $this->getJson("api/_test/records/{$foreign->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    });
});
