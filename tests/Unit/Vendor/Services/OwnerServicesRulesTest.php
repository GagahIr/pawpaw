<?php

use App\Actions\Admin\VendorServiceItem\CreateVendorServiceItem;
use App\Actions\Admin\VendorServiceItem\DeleteVendorServiceItem;
use App\Actions\Admin\VendorServiceItem\UpdateVendorServiceItem;

test('owner service item actions can be instantiated', function () {
    expect(new CreateVendorServiceItem)->toBeInstanceOf(CreateVendorServiceItem::class)
        ->and(new UpdateVendorServiceItem)->toBeInstanceOf(UpdateVendorServiceItem::class)
        ->and(new DeleteVendorServiceItem)->toBeInstanceOf(DeleteVendorServiceItem::class);
});
