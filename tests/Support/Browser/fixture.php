<?php

use App\Enums\StaffPosition;
use App\Models\BookingClinic;
use App\Models\BookingGrooming;
use App\Models\BookingPetHotel;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClient;
use App\Models\Vendor;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Fixtures\CreatesClientBookingData;
use Tests\Support\Fixtures\CreatesOwnerManagementData;
use Tests\Support\Fixtures\CreatesOwnerWorkflowData;
use Tests\Support\Fixtures\CreatesSuperAdminData;

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('Test fixtures may only run from the CLI.');
}
$app = require __DIR__.'/bootstrap.php';
$mode = $argv[1] ?? '';
if ($mode === 'reset') {
    if (config('database.default') === 'sqlite') {
        touch(config('database.connections.sqlite.database'));
    }
    $status = Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    fwrite(STDOUT, Artisan::output());
    exit($status);
}

if ($mode === 'super-admin') {
    if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'pawpaw_e2e_priority_test') {
        throw new RuntimeException('Super Admin global metrics require the dedicated PostgreSQL E2E database.');
    }
    // Global dashboard aggregates require a fresh data set; one browser worker owns this test database.
    DB::statement('TRUNCATE TABLE users, vendors RESTART IDENTITY CASCADE');
    $builder = new class
    {
        use CreatesSuperAdminData;
    };
    $data = $builder->superAdminFixture();
    echo json_encode([
        'admin' => $data['admin']->only(['id', 'name', 'email']) + ['password' => 'SuperPass123'],
        'client' => $data['client']->only(['id', 'name', 'email', 'username', 'phone_number', 'role_id']) + ['password' => 'ClientPass123'],
        'staff' => $data['staff']->only(['id', 'name', 'email', 'username', 'phone_number', 'role_id']) + ['password' => 'SuperPass123'],
        'vendor' => $data['vendor']->only(['id', 'name']), 'pending' => $data['pending']->only(['id', 'name']),
        'suffix' => strtolower(Str::random(10)), 'authFailed' => trans('auth.failed'), 'monthStart' => now()->startOfMonth()->toDateString(),
        'monthEnd' => now()->endOfMonth()->toDateString(), 'day3' => now()->startOfMonth()->addDays(2)->toDateString(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'super-admin-account') {
    $builder = new class
    {
        use CreatesSuperAdminData;
    };
    $role = $argv[2] ?? 'client';
    if (! in_array($role, ['client', 'owner', 'front_office', 'deleted-admin'], true)) {
        throw new InvalidArgumentException('Invalid role fixture.');
    }
    $user = $builder->superAdminUser($role === 'deleted-admin' ? 'super_admin' : $role,
        $role === 'deleted-admin' ? ['deleted_at' => now()] : []);
    echo json_encode($user->only(['id', 'email']) + ['password' => 'SuperPass123'], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-super-admin-user') {
    $user = User::where('email', $argv[2] ?? '')->first();
    echo json_encode($user ? $user->only(['id', 'name', 'username', 'email', 'phone_number', 'role_id', 'deleted_at']) + [
        'clientRelation' => $user->userClient()->exists(),
        'staff' => $user->vendorStaff()->get(['vendor_id', 'position'])->toArray(),
        'passwordMatches' => Hash::check($argv[3] ?? 'Passw0rd123', $user->password),
    ] : null, JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'super-admin-operations') {
    if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'pawpaw_e2e_priority_test') {
        throw new RuntimeException('Super Admin operations fixture requires the dedicated PostgreSQL E2E database.');
    }
    DB::statement('TRUNCATE TABLE users, vendors RESTART IDENTITY CASCADE');
    $builder = new class
    {
        use CreatesSuperAdminData;
    };
    $data = $builder->superAdminOperationsFixture();
    $primaryService = $data['services']['Clinic'];
    $primaryItem = $primaryService->vendorServiceItems->first();
    echo json_encode([
        'suffix' => $data['suffix'],
        'admin' => $data['admin']->only(['id', 'name', 'email']) + ['password' => 'SuperPass123'],
        'vendor' => $data['vendor']->only(['id', 'name', 'slug', 'email', 'contact', 'address', 'latitude', 'longitude', 'description']) + [
            'status_verification' => $data['vendor']->status_verification?->value,
            'status_subscription' => $data['vendor']->status_subscription?->value,
        ],
        'owner' => $data['owner']->only(['id', 'name', 'email', 'phone_number']) + ['password' => 'OwnerPass123'],
        'frontOffice' => $data['frontOffice']->only(['id', 'name', 'email', 'phone_number']),
        'primaryService' => ['id' => $primaryService->id, 'itemId' => $primaryItem->id, 'itemName' => $primaryItem->name, 'price' => $primaryItem->price],
        'otherVendor' => $data['otherVendor']->only(['id', 'name', 'email', 'contact']),
        'pendingVendor' => $data['pendingVendor']->only(['id', 'name', 'slug', 'email', 'contact']) + [
            'base' => 'http://'.$data['pendingVendor']->slug.'.localhost:8765',
        ],
        'pendingOwner' => $data['pendingOwner']->only(['id', 'name', 'email']) + ['password' => 'OwnerPass123'],
        'pendingSuspendedVendor' => $data['pendingSuspendedVendor']->only(['id', 'name', 'slug']),
        'rejectedVendor' => $data['rejectedVendor']->only(['id', 'name', 'slug']),
        'payments' => collect($data['payments'])->map(fn ($payment): array => $payment->only([
            'id', 'midtrans_order_id', 'midtrans_transaction_id', 'amount', 'currency', 'status', 'payment_details',
        ]) + ['vendor_name' => $payment->vendor?->name, 'vendor_email' => $payment->vendor?->email])->all(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-super-admin-vendor') {
    $vendor = Vendor::query()->with([
        'vendorStaff.user',
        'vendorServices.categoryService',
        'vendorServices.vendorServiceItems',
        'vendorOperatingHours',
    ])->find((int) ($argv[2] ?? 0));
    echo json_encode($vendor ? [
        'vendor' => $vendor->only(['id', 'name', 'slug', 'email', 'contact', 'address', 'latitude', 'longitude', 'description']) + [
            'status_verification' => $vendor->status_verification?->value,
            'status_subscription' => $vendor->status_subscription?->value,
        ],
        'staff' => $vendor->vendorStaff->map(fn ($staff): array => [
            'id' => $staff->id,
            'user_id' => $staff->user_id,
            'position' => $staff->position?->value,
            'name' => $staff->user?->name,
            'email' => $staff->user?->email,
            'phone_number' => $staff->user?->phone_number,
            'passwordMatchesOriginal' => $staff->user ? Hash::check($argv[3] ?? 'OwnerPass123', $staff->user->password) : false,
        ])->values()->all(),
        'services' => $vendor->vendorServices->map(fn ($service): array => [
            'id' => $service->id,
            'category' => $service->categoryService?->name,
            'status_service' => (bool) $service->status_service,
            'items' => $service->vendorServiceItems->map(fn ($item): array => $item->only(['id', 'name', 'price', 'duration', 'capacity']))->values()->all(),
        ])->values()->all(),
        'hours' => $vendor->vendorOperatingHours->sortBy('day_of_week')->map(fn ($hour): array => [
            'day_of_week' => $hour->day_of_week?->value,
            'open_time' => $hour->open_time,
            'close_time' => $hour->close_time,
            'is_closed' => (bool) $hour->is_closed,
        ])->values()->all(),
    ] : null, JSON_THROW_ON_ERROR);
    exit;
}
$fixtures = new class
{
    use CreatesClientBookingData;
};

if (in_array($mode, ['owner-management', 'owner-management-empty'], true)) {
    $management = new class
    {
        use CreatesOwnerManagementData;
    };
    $data = $management->createOwnerManagementFixture($mode !== 'owner-management-empty');
    $services = [];
    foreach ($data['services'] as $category => $service) {
        $services[$category] = ['id' => $service->id, 'categoryId' => $service->category_service_id,
            'itemId' => $service->vendorServiceItems->first()->id];
    }
    echo json_encode(['vendorId' => $data['vendor']->id, 'slug' => $data['vendor']->slug,
        'base' => 'http://'.$data['vendor']->slug.'.localhost:8765',
        'owner' => ['email' => $data['owner']->email, 'password' => 'Passw0rd123'],
        'frontOffice' => ['email' => $data['frontOffice']->email, 'password' => 'Passw0rd123'],
        'client' => ['email' => $data['client']->email, 'password' => 'Passw0rd123'],
        'services' => $services, 'monthStart' => now()->startOfMonth()->toDateString(),
        'monthEnd' => now()->endOfMonth()->toDateString(), 'day4' => now()->startOfMonth()->addDays(3)->toDateString(),
        'previousStart' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
        'previousEnd' => now()->subMonthNoOverflow()->endOfMonth()->toDateString(),
        'monday' => now()->next('Monday')->toDateString(), 'sunday' => now()->next('Sunday')->toDateString(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'test-image') {
    $image = imagecreatetruecolor(16, 16);
    ob_start();
    imagepng($image);
    echo json_encode(['base64' => base64_encode(ob_get_clean())], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'owner-workflows' || $mode === 'owner-workflows-no-staff') {
    $workflow = new class
    {
        use CreatesOwnerWorkflowData;
    };
    $data = $workflow->createOwnerWorkflowFixture();
    if ($mode === 'owner-workflows-no-staff') {
        VendorStaff::where('user_id', $data['frontOffice']->id)->delete();
        $data['frontOffice']->delete();
    }
    $records = [];
    foreach ($data['records'] as $code => $statuses) {
        foreach ($statuses as $status => $record) {
            $records[$code][$status] = ['id' => $record->id, 'clientId' => $record->userClient->user_id,
                'email' => $record->userClient->user->email, 'password' => 'Passw0rd123',
                'phone' => $record->userClient->user->phone_number];
        }
    }
    echo json_encode(['vendorId' => $data['vendor']->id, 'slug' => $data['vendor']->slug,
        'vendorName' => $data['vendor']->name, 'base' => 'http://'.$data['vendor']->slug.'.localhost:8765',
        'owner' => ['id' => $data['owner']->id, 'email' => $data['owner']->email, 'password' => 'Passw0rd123'],
        'frontOffice' => ['email' => $data['frontOffice']->email, 'password' => 'Passw0rd123'],
        'client' => ['email' => $data['client']->email, 'password' => 'Passw0rd123'],
        'records' => $records, 'suffix' => strtolower(Str::random(10)), 'pendingDate' => now()->addDays(3)->toDateString(),
        'items' => collect(['CLI' => 'Clinic', 'HTL' => 'Pet Hotel', 'GRM' => 'Grooming'])->mapWithKeys(fn ($category, $code): array => [
            $code => $data['services'][$category]->vendorServiceItems()->orderBy('id')->pluck('id')->all(),
        ]),
        'duplicateVendor' => Vendor::factory()->create()->only(['name', 'email', 'contact']),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-owner-workflows') {
    $vendor = Vendor::findOrFail((int) ($argv[2] ?? 0));
    app('vendor.context')->set($vendor);
    $records = [];
    foreach (['CLI' => BookingClinic::class, 'HTL' => BookingPetHotel::class, 'GRM' => BookingGrooming::class] as $code => $model) {
        $records[$code] = $model::all()->map(fn ($record): array => $record->only(['id', 'status', 'user_client_id']))->all();
    }
    echo json_encode(['vendor' => $vendor->only(['name', 'slug', 'email', 'address', 'contact', 'description', 'logo']),
        'logoExists' => $vendor->logo ? Storage::disk('public')->exists($vendor->logo) : false,
        'staff' => $vendor->vendorStaff()->with('user')->get()->map(fn ($staff): array => [
            'id' => $staff->id, 'userId' => $staff->user_id, 'name' => $staff->user->name,
            'email' => $staff->user->email, 'position' => $staff->position->value,
        ])->all(), 'records' => $records], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-owner-management') {
    $vendor = Vendor::findOrFail((int) ($argv[2] ?? 0));
    app('vendor.context')->set($vendor);
    echo json_encode([
        'hours' => $vendor->vendorOperatingHours()->orderBy('day_of_week')->get()->toArray(),
        'services' => $vendor->vendorServices()->get()->toArray(),
        'items' => VendorServiceItem::withTrashed()->get()->toArray(),
    ], JSON_THROW_ON_ERROR);
    exit;
}

if ($mode === 'owner-login') {
    $suffix = strtolower(Str::random(12));
    $vendor = $fixtures->createVendor(['name' => 'Owner Login '.$suffix]);
    $owner = User::factory()->create([
        'role_id' => Role::firstOrCreate(['name' => 'owner'])->id,
        'email' => 'owner-'.$suffix.'@example.test', 'password' => 'OldOwnerPass123',
    ]);
    VendorStaff::create([
        'vendor_id' => $vendor->id, 'user_id' => $owner->id, 'position' => StaffPosition::Owner,
    ]);
    echo json_encode(['id' => $owner->id, 'email' => $owner->email, 'slug' => $vendor->slug,
        'password' => 'OldOwnerPass123', 'base' => 'http://'.$vendor->slug.'.localhost:8765'], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'owner-login-scenarios') {
    $suffix = strtolower(Str::random(10));
    $ownerRoleId = Role::firstOrCreate(['name' => 'owner'])->id;

    $vendorA = $fixtures->createVendor(['name' => 'Mitra Login A '.$suffix]);
    $phoneA = '0819'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
    $ownerA = User::factory()->afterMaking(function (User $u): void {
        unset($u->email_verified_at);
    })->create([
        'name' => 'Owner A '.$suffix,
        'username' => 'ownera_'.$suffix,
        'email' => 'ownera-'.$suffix.'@example.test',
        'phone_number' => $phoneA,
        'password' => 'OwnerPass123',
        'role_id' => $ownerRoleId,
    ]);
    VendorStaff::create(['vendor_id' => $vendorA->id, 'user_id' => $ownerA->id, 'position' => StaffPosition::Owner]);

    $vendorB = $fixtures->createVendor(['name' => 'Mitra Login B '.$suffix]);
    $ownerB = User::factory()->afterMaking(function (User $u): void {
        unset($u->email_verified_at);
    })->create([
        'name' => 'Owner B '.$suffix,
        'username' => 'ownerb_'.$suffix,
        'email' => 'ownerb-'.$suffix.'@example.test',
        'phone_number' => '0818'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'OwnerPass123',
        'role_id' => $ownerRoleId,
    ]);
    VendorStaff::create(['vendor_id' => $vendorB->id, 'user_id' => $ownerB->id, 'position' => StaffPosition::Owner]);

    $client = $fixtures->createClientUser([
        'username' => 'client_ol_'.$suffix,
        'email' => 'client-ol-'.$suffix.'@example.test',
        'password' => 'OwnerPass123',
    ]);

    $pendingVendor = $fixtures->createVendor([
        'name' => 'Mitra Pending '.$suffix,
        'status_verification' => 'pending',
        'status_subscription' => 'inactive',
    ]);
    $pendingOwner = User::factory()->afterMaking(function (User $u): void {
        unset($u->email_verified_at);
    })->create([
        'name' => 'Pending Owner '.$suffix,
        'username' => 'pending_'.$suffix,
        'email' => 'pending-'.$suffix.'@example.test',
        'phone_number' => '0817'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'OwnerPass123',
        'role_id' => $ownerRoleId,
    ]);
    VendorStaff::create(['vendor_id' => $pendingVendor->id, 'user_id' => $pendingOwner->id, 'position' => StaffPosition::Owner]);

    $inactiveVendor = $fixtures->createVendor([
        'name' => 'Mitra Inactive '.$suffix,
        'status_verification' => 'approved',
        'status_subscription' => 'inactive',
    ]);
    $inactiveOwner = User::factory()->afterMaking(function (User $u): void {
        unset($u->email_verified_at);
    })->create([
        'name' => 'Inactive Owner '.$suffix,
        'username' => 'inactive_'.$suffix,
        'email' => 'inactive-'.$suffix.'@example.test',
        'phone_number' => '0816'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'OwnerPass123',
        'role_id' => $ownerRoleId,
    ]);
    VendorStaff::create(['vendor_id' => $inactiveVendor->id, 'user_id' => $inactiveOwner->id, 'position' => StaffPosition::Owner]);

    echo json_encode([
        'vendorA' => [
            'name' => $vendorA->name,
            'slug' => $vendorA->slug,
            'base' => 'http://'.$vendorA->slug.'.localhost:8765',
        ],
        'ownerA' => [
            'email' => $ownerA->email,
            'username' => $ownerA->username,
            'phone' => $phoneA,
            'plusPhone' => '+62'.substr($phoneA, 1),
            'password' => 'OwnerPass123',
        ],
        'ownerB' => ['email' => $ownerB->email, 'password' => 'OwnerPass123'],
        'client' => ['email' => $client->email, 'password' => 'OwnerPass123'],
        'pending' => [
            'base' => 'http://'.$pendingVendor->slug.'.localhost:8765',
            'email' => $pendingOwner->email,
            'password' => 'OwnerPass123',
        ],
        'inactive' => [
            'base' => 'http://'.$inactiveVendor->slug.'.localhost:8765',
            'email' => $inactiveOwner->email,
            'password' => 'OwnerPass123',
        ],
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'owner-reset-link') {
    $links = [];
    $log = dirname($app->storagePath()).'/owner-reset-links.jsonl';
    foreach (is_file($log) ? file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        $link = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        if ($link['email'] === ($argv[2] ?? '')) {
            $links[] = $link['url'];
        }
    }
    echo json_encode($links, JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'client-login') {
    $suffix = strtolower(Str::random(10));
    $phone = '0812'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
    $client = $fixtures->createClientUser([
        'name' => 'Amanda Login '.$suffix,
        'username' => 'amanda_login_'.$suffix,
        'email' => 'client-login-'.$suffix.'@example.test',
        'phone_number' => $phone,
        'password' => 'Passw0rd123',
    ]);
    $ownerRole = Role::firstOrCreate(['name' => 'owner']);
    $owner = User::factory()->afterMaking(function (User $u): void {
        unset($u->email_verified_at);
    })->create([
        'name' => 'Owner NonClient '.$suffix,
        'username' => 'owner_nc_'.$suffix,
        'email' => 'owner-nc-'.$suffix.'@example.test',
        'phone_number' => '0813'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'Passw0rd123',
        'role_id' => $ownerRole->id,
    ]);
    $deleted = $fixtures->createClientUser([
        'name' => 'Deleted Client '.$suffix,
        'username' => 'deleted_cl_'.$suffix,
        'email' => 'deleted-cl-'.$suffix.'@example.test',
        'phone_number' => '0814'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'Passw0rd123',
    ]);
    $deleted->forceFill(['deleted_at' => now()])->save();

    echo json_encode([
        'suffix' => $suffix,
        'client' => [
            'id' => $client->id,
            'name' => $client->name,
            'email' => $client->email,
            'phone' => $phone,
            'formattedPhone' => '('.substr($phone, 0, 4).') '.substr($phone, 4, 4).'-'.substr($phone, 8),
            'password' => 'Passw0rd123',
        ],
        'owner' => [
            'id' => $owner->id,
            'email' => $owner->email,
            'password' => 'Passw0rd123',
        ],
        'deletedClient' => [
            'id' => $deleted->id,
            'email' => $deleted->email,
            'password' => 'Passw0rd123',
        ],
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'client-reset-link') {
    $links = [];
    $log = dirname($app->storagePath()).'/client-reset-links.jsonl';
    foreach (is_file($log) ? file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        $link = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        if ($link['email'] === ($argv[2] ?? '')) {
            $links[] = $link['url'];
        }
    }
    echo json_encode($links, JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-client-login') {
    $email = $argv[2] ?? '';
    $password = $argv[3] ?? 'Passw0rd123';
    $user = User::where('email', $email)->first();
    echo json_encode([
        'users' => User::where('email', $email)->count(),
        'profiles' => $user ? UserClient::where('user_id', $user->id)->count() : 0,
        'passwordMatches' => $user ? Hash::check($password, $user->password) : false,
    ], JSON_THROW_ON_ERROR);
    exit;
}

if ($mode === 'inspect') {
    $user = User::findOrFail((int) ($argv[2] ?? 0));
    echo json_encode($user->only(['name', 'username', 'email', 'phone_number', 'avatar']), JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-registration') {
    $email = $argv[2] ?? '';
    echo json_encode([
        'users' => User::where('email', $email)->count(),
        'profiles' => UserClient::whereHas('user', fn ($query) => $query->where('email', $email))->count(),
        'vendors' => Vendor::where('email', $email)->count(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-bookings') {
    $user = User::findOrFail((int) ($argv[2] ?? 0));
    $result = [];
    foreach (['clinic' => BookingClinic::class, 'grooming' => BookingGrooming::class, 'hotel' => BookingPetHotel::class] as $type => $model) {
        // Read stored local dates; Eloquent JSON serializes midnight to UTC on the previous day.
        $result[$type] = $model::where('user_client_id', $user->userClient->id)->get()
            ->map(fn ($booking): array => $booking->getAttributes())->all();
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'registration-identity') {
    $suffix = strtolower(Str::random(12));
    echo json_encode([
        'suffix' => $suffix, 'email' => $suffix.'@example.test',
        'ownerEmail' => 'owner-'.$suffix.'@example.test',
        'phone' => '08'.random_int(1000000000, 9999999999),
        'ownerPhone' => '08'.random_int(1000000000, 9999999999),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'client-registration') {
    Role::firstOrCreate(['name' => 'client']);
    $suffix = strtolower(Str::random(10));
    $existingClient = $fixtures->createClientUser([
        'name' => 'Existing Client '.$suffix,
        'username' => 'existing_'.$suffix,
        'email' => 'existing-'.$suffix.'@example.test',
        'phone_number' => '0815'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'Passw0rd123',
    ]);
    echo json_encode([
        'suffix' => $suffix,
        'fresh' => [
            'name' => 'Amanda Dealova',
            'username' => 'amanda_'.$suffix,
            'phone' => '0816'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'email' => 'amanda-'.$suffix.'@example.test',
            'password' => 'Passw0rd123',
        ],
        'existing' => [
            'username' => $existingClient->username,
            'phone' => $existingClient->phone_number,
            'email' => $existingClient->email,
        ],
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-client-registration') {
    $email = strtolower(trim($argv[2] ?? ''));
    $user = User::with('role')->where('email', $email)->first();
    echo json_encode([
        'users' => User::where('email', $email)->count(),
        'profiles' => $user ? UserClient::where('user_id', $user->id)->count() : 0,
        'role' => $user?->role?->name,
        'bcrypt' => $user ? str_starts_with($user->password, '$2y$') : false,
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'owner-registration') {
    Role::firstOrCreate(['name' => 'owner']);
    foreach (['Clinic', 'Grooming', 'Pet Hotel'] as $category) {
        CategoryService::firstOrCreate(['name' => $category]);
    }
    $suffix = strtolower(Str::random(10));
    $existing = $fixtures->createVendor([
        'name' => 'Klinik Existing '.$suffix,
        'slug' => 'klinik-existing-'.$suffix,
        'contact' => '0817'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'email' => 'existing-vendor-'.$suffix.'@example.test',
    ]);
    $vendorName = 'Pawtner Vet '.$suffix;
    echo json_encode([
        'suffix' => $suffix,
        'vendorName' => $vendorName,
        'slug' => Str::slug($vendorName),
        'contact' => '0818'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'email' => 'mitra-'.$suffix.'@example.test',
        'ownerName' => 'Owner '.$suffix,
        'ownerPhone' => '0819'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
        'ownerEmail' => 'owner-'.$suffix.'@example.test',
        'password' => 'Passw0rd123',
        'existing' => [
            'name' => $existing->name,
            'contact' => $existing->contact,
            'email' => $existing->email,
        ],
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-owner-registration') {
    $vendorEmail = strtolower(trim($argv[2] ?? ''));
    $ownerEmail = strtolower(trim($argv[3] ?? ''));
    $vendor = Vendor::where('email', $vendorEmail)->first();
    $owner = User::with('role')->where('email', $ownerEmail)->first();
    echo json_encode([
        'vendorExists' => $vendor !== null,
        'slug' => $vendor?->slug,
        'address' => $vendor?->address,
        'statusVerification' => $vendor?->status_verification?->value,
        'statusSubscription' => $vendor?->status_subscription?->value,
        'servicesCount' => $vendor ? $vendor->vendorServices()->count() : 0,
        'hoursCount' => $vendor ? $vendor->vendorOperatingHours()->count() : 0,
        'ownerExists' => $owner !== null,
        'ownerRole' => $owner?->role?->name,
        'bcrypt' => $owner ? str_starts_with($owner->password, '$2y$') : false,
        'staffOwnerExists' => $vendor && $owner
            ? VendorStaff::where('vendor_id', $vendor->id)->where('user_id', $owner->id)->where('position', StaffPosition::Owner->value)->exists()
            : false,
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($mode === 'inspect-race') {
    $token = $argv[3] ?? '';
    if (config('database.default') !== 'pgsql' || ! preg_match('/^tc-resv-(012|013)-[a-f0-9-]+$/', $token)) {
        throw new RuntimeException('Race inspection requires the PostgreSQL browser harness and a valid test token.');
    }
    $result = ['records' => [], 'requests' => []];
    foreach (['clinic' => BookingClinic::class, 'grooming' => BookingGrooming::class, 'hotel' => BookingPetHotel::class] as $type => $model) {
        $result['records'][$type] = $model::where('vendor_service_item_id', (int) ($argv[2] ?? 0))
            ->get()->map(fn ($booking): array => $booking->getAttributes())->all();
    }
    $log = dirname($app->storagePath()).'/race-requests.jsonl';
    foreach (is_file($log) ? file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        if ($event['id'] === $token.'-a' || $event['id'] === $token.'-b') {
            $result['requests'][] = $event;
        }
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit;
}
if (! in_array($mode, ['race', 'booking', 'booking-closed-today', 'booking-past-slot', 'booking-full', 'booking-access', 'search', 'history', 'profile', 'warning-3', 'warning-4', 'blocked-5', 'blocked-6'], true)) {
    throw new InvalidArgumentException('Unknown fixture scenario.');
}

$suffix = strtolower(Str::random(10));
$user = $fixtures->createClientUser([
    'name' => 'Amanda Dealova', 'username' => 'amanda_'.$suffix,
    'email' => $suffix.'@example.test', 'password' => 'Passw0rd123',
]);
$result = ['id' => $user->id, 'email' => $user->email, 'password' => 'Passw0rd123'];

if ($mode === 'booking') {
    $vendor = $fixtures->createVendor(['name' => 'Klinik Reservasi '.$suffix]);
    $fixtures->openEveryDay($vendor);
    $clinic = $fixtures->addService($vendor, 'Clinic', [[
        'name' => 'Konsultasi & Vaksin '.$suffix, 'price' => 150000, 'duration' => 30, 'capacity' => 1,
    ]]);
    $grooming = $fixtures->addService($vendor, 'Grooming', [[
        'name' => 'Grooming Prioritas '.$suffix, 'price' => 85000, 'duration' => 60, 'capacity' => 1,
    ]]);
    $hotel = $fixtures->addService($vendor, 'Pet Hotel', [[
        'name' => 'Hotel Prioritas '.$suffix, 'price' => 100000, 'duration' => 1440, 'capacity' => 1,
    ]]);
    $result += [
        'slug' => $vendor->slug,
        'clinicName' => $clinic->vendorServiceItems->first()->name,
        'groomingName' => $grooming->vendorServiceItems->first()->name,
        'hotelName' => $hotel->vendorServiceItems->first()->name,
        'clinicItemId' => $clinic->vendorServiceItems->first()->id,
        'groomingItemId' => $grooming->vendorServiceItems->first()->id,
        'hotelItemId' => $hotel->vendorServiceItems->first()->id,
        'yesterday' => now()->subDay()->toDateString(),
        'tomorrow' => now()->addDay()->toDateString(),
        'day2' => now()->addDays(2)->toDateString(),
        'day3' => now()->addDays(3)->toDateString(),
        'day4' => now()->addDays(4)->toDateString(),
        'day5' => now()->addDays(5)->toDateString(),
        'day31' => now()->addDays(31)->toDateString(),
        'day37' => now()->addDays(37)->toDateString(),
        'day91' => now()->addDays(91)->toDateString(),
    ];
}

if ($mode === 'booking-closed-today') {
    $vendor = $fixtures->createVendor(['name' => 'Klinik Tutup Hari Ini '.$suffix]);
    $fixtures->openEveryDay($vendor);
    $vendor->vendorOperatingHours()
        ->where('day_of_week', now()->dayOfWeekIso - 1)
        ->update(['is_closed' => true, 'open_time' => null, 'close_time' => null]);
    $clinic = $fixtures->addService($vendor, 'Clinic', [[
        'name' => 'Konsultasi Tutup '.$suffix, 'price' => 150000, 'duration' => 30, 'capacity' => 1,
    ]]);
    $result += [
        'slug' => $vendor->slug,
        'clinicItemId' => $clinic->vendorServiceItems->first()->id,
        'today' => now()->toDateString(),
        'tomorrow' => now()->addDay()->toDateString(),
    ];
}

if ($mode === 'booking-past-slot') {
    $vendor = $fixtures->createVendor(['name' => 'Klinik Slot Lewat '.$suffix]);
    $fixtures->openEveryDay($vendor, open: '00:00:00', close: '23:30:00');
    $clinic = $fixtures->addService($vendor, 'Clinic', [[
        'name' => 'Konsultasi Slot Lewat '.$suffix, 'price' => 150000, 'duration' => 30, 'capacity' => 1,
    ]]);
    $result += [
        'slug' => $vendor->slug,
        'clinicItemId' => $clinic->vendorServiceItems->first()->id,
        'today' => now()->toDateString(),
    ];
}

if ($mode === 'booking-full') {
    $vendor = $fixtures->createVendor(['name' => 'Klinik Penuh '.$suffix]);
    $fixtures->openEveryDay($vendor);
    $clinic = $fixtures->addService($vendor, 'Clinic', [[
        'name' => 'Klinik Penuh '.$suffix, 'price' => 150000, 'duration' => 60, 'capacity' => 1,
    ]]);
    $hotel = $fixtures->addService($vendor, 'Pet Hotel', [[
        'name' => 'Hotel Penuh '.$suffix, 'price' => 100000, 'duration' => 1440, 'capacity' => 1,
    ]]);
    $holder = $fixtures->createClientUser(['username' => 'holder_'.$suffix, 'email' => 'holder-'.$suffix.'@example.test']);
    $fixtures->createAppointment($holder, $clinic->vendorServiceItems->first(), now()->addDays(2), timeSlot: 600, status: 'pending');
    $fixtures->createPetHotelBooking($holder, $hotel->vendorServiceItems->first(), now()->addDays(2), now()->addDays(5), status: 'confirmed');
    $result += [
        'slug' => $vendor->slug,
        'clinicItemId' => $clinic->vendorServiceItems->first()->id,
        'hotelItemId' => $hotel->vendorServiceItems->first()->id,
        'day2' => now()->addDays(2)->toDateString(),
        'day3' => now()->addDays(3)->toDateString(),
        'day4' => now()->addDays(4)->toDateString(),
    ];
}

if ($mode === 'booking-access') {
    $activeVendor = $fixtures->createVendor(['name' => 'Klinik Akses Aktif '.$suffix]);
    $fixtures->openEveryDay($activeVendor);
    $fixtures->addService($activeVendor, 'Clinic');
    $pendingVendor = $fixtures->createVendor(['name' => 'Klinik Pending '.$suffix, 'status_verification' => 'pending']);
    $inactiveVendor = $fixtures->createVendor(['name' => 'Klinik Inactive '.$suffix, 'status_subscription' => 'inactive']);
    $suspended = $fixtures->createClientUser([
        'username' => 'suspended_'.$suffix, 'email' => 'suspended-'.$suffix.'@example.test', 'password' => 'Passw0rd123',
    ]);
    $suspended->userClient->update(['count_fake_booking' => 5]);
    $result += [
        'activeSlug' => $activeVendor->slug,
        'pendingSlug' => $pendingVendor->slug,
        'inactiveSlug' => $inactiveVendor->slug,
        'suspended' => ['id' => $suspended->id, 'email' => $suspended->email, 'password' => 'Passw0rd123'],
    ];
}

if ($mode === 'race') {
    if (config('database.default') !== 'pgsql') {
        throw new RuntimeException('Concurrent browser tests require the PostgreSQL configuration.');
    }
    $other = $fixtures->createClientUser(['username' => 'second_'.$suffix, 'email' => 'second-'.$suffix.'@example.test', 'password' => 'Passw0rd123']);
    $vendor = $fixtures->createVendor(['name' => 'Klinik Konkuren '.$suffix]);
    $fixtures->openEveryDay($vendor);
    $result += ['slug' => $vendor->slug, 'userClientId' => $user->userClient->id, 'items' => [],
        'second' => ['id' => $other->id, 'email' => $other->email, 'password' => 'Passw0rd123', 'userClientId' => $other->userClient->id],
        'day5' => now()->addDays(5)->toDateString(), 'day10' => now()->addDays(10)->toDateString(),
        'day11' => now()->addDays(11)->toDateString(), 'day12' => now()->addDays(12)->toDateString(),
        'day13' => now()->addDays(13)->toDateString(),
    ];
    foreach (['Clinic', 'Grooming', 'Pet Hotel'] as $category) {
        $service = $fixtures->addService($vendor, $category, [[
            'name' => $category.' Kapasitas Terakhir '.$suffix, 'price' => 100000,
            'duration' => $category === 'Pet Hotel' ? 1440 : 60, 'capacity' => 1,
        ]]);
        $result['items'][$category] = ['id' => $service->vendorServiceItems->first()->id, 'name' => $service->vendorServiceItems->first()->name];
    }
}

if (preg_match('/^(warning|blocked)-(\d+)$/', $mode, $matches)) {
    $user->userClient->update(['count_fake_booking' => (int) $matches[2]]);
}
if ($mode === 'profile') {
    $other = $fixtures->createClientUser(['username' => 'other_'.$suffix]);
    $result['duplicateEmail'] = $other->email;
    $result['duplicateUsername'] = $other->username;
}
if ($mode === 'search') {
    $names = [];
    foreach (['Clinic', 'Grooming', 'Pet Hotel'] as $category) {
        $vendor = $fixtures->createVendor(['name' => 'Sehat '.$category.' '.$suffix, 'address' => 'Jl. Ijen '.$suffix]);
        $fixtures->addService($vendor, $category);
        $names[$category] = $vendor->name;
    }
    $hidden = [];
    foreach ([['status_verification' => 'pending'], ['status_verification' => 'rejected'],
        ['status_subscription' => 'inactive'], ['status_subscription' => 'suspended'],
        ['subscription_expired_at' => now()->subDay()]] as $index => $attributes) {
        $vendor = $fixtures->createVendor(array_replace(['name' => 'Hidden '.$index.' '.$suffix], $attributes));
        $fixtures->addService($vendor);
        $hidden[] = $vendor->name;
    }
    $result += ['names' => $names, 'hidden' => $hidden, 'keyword' => $suffix];
    if (($argv[2] ?? '') === 'expired-status') {
        $vendor = $fixtures->createVendor(['name' => 'Hidden expired '.$suffix, 'status_subscription' => 'expired']);
        $fixtures->addService($vendor);
        $result['hidden'][] = $vendor->name;
    }
}
if ($mode === 'history') {
    $vendor = $fixtures->createVendor(['name' => 'Klinik Sehat '.$suffix]);
    $service = $fixtures->addService($vendor, 'Clinic', [
        ['name' => 'Konsultasi Pending', 'price' => 150000, 'duration' => 60, 'capacity' => 1],
        ['name' => 'Konsultasi Confirmed', 'price' => 120000, 'duration' => 60, 'capacity' => 1],
    ]);
    $pending = $fixtures->createAppointment($user, $service->vendorServiceItems[0], now()->addDays(2));
    $fixtures->createAppointment($user, $service->vendorServiceItems[1], now()->addDays(3), status: 'confirmed');
    foreach (['completed', 'cancelled', 'rejected', 'pending'] as $status) {
        $name = $status === 'pending' ? 'Riwayat Kedaluwarsa' : 'Riwayat '.$status;
        $item = $service->vendorServiceItems()->create(['name' => $name, 'price' => 90000, 'duration' => 30, 'capacity' => 1]);
        $fixtures->createAppointment($user, $item, now()->subDays(2), status: $status);
    }
    $grooming = $fixtures->addService($vendor, 'Grooming', [['name' => 'Mandi Bulu', 'price' => 80000, 'duration' => 60, 'capacity' => 1]]);
    $fixtures->createAppointment($user, $grooming->vendorServiceItems->first(), now()->addDays(2), type: 'grooming');
    $fixtures->createAppointment($user, $grooming->vendorServiceItems->first(), now()->addDays(3), type: 'grooming');
    $hotel = $fixtures->addService($vendor, 'Pet Hotel', [['name' => 'Hotel Kucing', 'price' => 100000, 'duration' => 1440, 'capacity' => 1]]);
    $fixtures->createPetHotelBooking($user, $hotel->vendorServiceItems->first(), now()->addDays(2), now()->addDays(4));
    $result += ['vendor' => $vendor->name, 'pendingId' => $pending->id,
        'from' => now()->addDays(2)->toDateString(), 'to' => now()->addDays(3)->toDateString()];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
