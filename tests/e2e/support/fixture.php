<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesClientBookingData;

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('Test fixtures may only run from the CLI.');
}
$app = require __DIR__.'/bootstrap.php';
$mode = $argv[1] ?? '';
if ($mode === 'reset') {
    touch(config('database.connections.sqlite.database'));
    $status = Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    fwrite(STDOUT, Artisan::output());
    exit($status);
}

$fixtures = new class
{
    use CreatesClientBookingData;
};

if ($mode === 'inspect') {
    $user = User::findOrFail((int) ($argv[2] ?? 0));
    echo json_encode($user->only(['name', 'username', 'email', 'phone_number', 'avatar']), JSON_THROW_ON_ERROR);
    exit;
}
if (! in_array($mode, ['search', 'history', 'profile', 'warning-3', 'warning-4', 'blocked-5', 'blocked-6'], true)) {
    throw new InvalidArgumentException('Unknown fixture scenario.');
}

$suffix = strtolower(Str::random(10));
$user = $fixtures->createClientUser([
    'name' => 'Amanda Dealova', 'username' => 'amanda_'.$suffix,
    'email' => $suffix.'@example.test', 'password' => 'Passw0rd123',
]);
$result = ['id' => $user->id, 'email' => $user->email, 'password' => 'Passw0rd123'];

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
        ['status_subscription' => 'expired'], ['subscription_expired_at' => now()->subDay()]] as $index => $attributes) {
        $vendor = $fixtures->createVendor(array_replace(['name' => 'Hidden '.$index.' '.$suffix], $attributes));
        $fixtures->addService($vendor);
        $hidden[] = $vendor->name;
    }
    $result += ['names' => $names, 'hidden' => $hidden, 'keyword' => $suffix];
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
        $s = $fixtures->addService($vendor, 'Clinic', [['name' => $name, 'price' => 90000, 'duration' => 30, 'capacity' => 1]]);
        $fixtures->createAppointment($user, $s->vendorServiceItems->first(), now()->subDays(2), status: $status);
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
