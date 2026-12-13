<?php

use App\DTOs\LoginClientData;
use App\DTOs\ManageStaffData;
use App\Enums\DayOfWeek;
use App\Enums\StaffPosition;
use App\Enums\SystemMessage;

describe('Enums', function () {
    test('DayOfWeek enum has correct day values and Indonesian labels', function () {
        expect(DayOfWeek::Monday->value)->toBe(0)
            ->and(DayOfWeek::Monday->label())->toBe('Senin')
            ->and(DayOfWeek::Friday->value)->toBe(4)
            ->and(DayOfWeek::Friday->label())->toBe('Jumat')
            ->and(DayOfWeek::Sunday->value)->toBe(6)
            ->and(DayOfWeek::Sunday->label())->toBe('Minggu');
    });

    test('StaffPosition enum defines correct roles', function () {
        expect(StaffPosition::Owner->value)->toBe('owner')
            ->and(StaffPosition::FrontOffice->value)->toBe('front_office');
    });

    test('SystemMessage enum returns expected text values', function () {
        expect(SystemMessage::CLIENT_LOGIN_SUCCESS->value)
            ->toContain('Login akun pelanggan berhasil')
            ->and(SystemMessage::INVALID_CREDENTIALS->value)
            ->toBe('Email atau password salah, atau akun tidak terdaftar.');
    });
});

describe('DTOs', function () {
    test('LoginClientData instantiates correctly with defaults', function () {
        $dto = new LoginClientData(
            identifier: 'user@example.com',
            password: 'secretpassword',
        );

        expect($dto->identifier)->toBe('user@example.com')
            ->and($dto->password)->toBe('secretpassword')
            ->and($dto->remember)->toBeFalse();
    });

    test('LoginClientData accepts custom remember value', function () {
        $dto = new LoginClientData(
            identifier: '081234567890',
            password: 'secretpassword',
            remember: true,
        );

        expect($dto->remember)->toBeTrue();
    });

    test('ManageStaffData initializes correctly', function () {
        $dto = new ManageStaffData(
            name: 'Budi Santoso',
            email: 'budi@example.com',
            phone_number: '081298765432',
            password: 'password123',
            position: StaffPosition::FrontOffice->value,
        );

        expect($dto->name)->toBe('Budi Santoso')
            ->and($dto->email)->toBe('budi@example.com')
            ->and($dto->phone_number)->toBe('081298765432')
            ->and($dto->position)->toBe(StaffPosition::FrontOffice->value)
            ->and($dto->password)->toBe('password123');
    });
});
