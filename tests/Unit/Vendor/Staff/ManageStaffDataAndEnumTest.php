<?php

use App\DTOs\ManageStaffData;
use App\Enums\StaffPosition;

test('staff position enum has expected cases', function () {
    expect(StaffPosition::Owner->value)->toBe('owner')
        ->and(StaffPosition::FrontOffice->value)->toBe('front_office');
});

test('manage staff data dto stores properties', function () {
    $dto = new ManageStaffData(
        name: 'Budi Santoso',
        email: 'budi@klinik.test',
        phone_number: '081234567890',
        password: 'password123',
        position: StaffPosition::FrontOffice->value,
    );

    expect($dto->name)->toBe('Budi Santoso')
        ->and($dto->email)->toBe('budi@klinik.test')
        ->and($dto->phone_number)->toBe('081234567890')
        ->and($dto->position)->toBe('front_office')
        ->and($dto->password)->toBe('password123');
});
