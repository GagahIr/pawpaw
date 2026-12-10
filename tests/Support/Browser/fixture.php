<?php

use App\Enums\StaffPosition;
use App\Models\BookingClinic;
use App\Models\BookingGrooming;
use App\Models\BookingPetHotel;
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
    foreach (['grooming' => BookingGrooming::class, 'hotel' => BookingPetHotel::class] as $type => $model) {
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
if (! in_array($mode, ['race', 'booking', 'search', 'history', 'profile', 'warning-3', 'warning-4', 'blocked-5', 'blocked-6'], true)) {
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
    $grooming = $fixtures->addService($vendor, 'Grooming', [[
        'name' => 'Grooming Prioritas '.$suffix, 'price' => 85000, 'duration' => 60, 'capacity' => 1,
    ]]);
    $hotel = $fixtures->addService($vendor, 'Pet Hotel', [[
        'name' => 'Hotel Prioritas '.$suffix, 'price' => 100000, 'duration' => 1440, 'capacity' => 1,
    ]]);
    $result += [
        'slug' => $vendor->slug, 'groomingName' => $grooming->vendorServiceItems->first()->name,
        'hotelName' => $hotel->vendorServiceItems->first()->name,
        'groomingItemId' => $grooming->vendorServiceItems->first()->id,
        'hotelItemId' => $hotel->vendorServiceItems->first()->id,
        'tomorrow' => now()->addDay()->toDateString(), 'day2' => now()->addDays(2)->toDateString(),
        'day3' => now()->addDays(3)->toDateString(), 'day4' => now()->addDays(4)->toDateString(),
        'day5' => now()->addDays(5)->toDateString(), 'day37' => now()->addDays(37)->toDateString(),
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
