<?php

use App\Actions\Admin\Booking\CreateGroomingBookingAction;
use App\Models\User;
use App\Models\VendorServiceItem;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use App\Models\CategoryService;

new #[Layout('layouts.admin')] class extends Component {
    public string $customerSearch = '';
    public ?int $userId = null;
    public string $selectedCustomerName = '';
    public ?int $serviceItemId = null;
    public string $date = '';
    public string $time = '';

    #[Computed]
    public function customers(): Collection
    {
        $search = trim($this->customerSearch);

        if (mb_strlen($search) < 2) {
            return collect();
        }

        return User::query()
            ->whereHas('role', fn($query) => $query->where('name', 'client'))
            ->whereHas('userClient')
            ->where(function ($query) use ($search) {
                $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'phone_number', 'email']);
    }

    #[Computed]
    public function clinicServices(): Collection
    {
        return VendorServiceItem::query()
            ->whereHas('vendorService', fn($query) => $query->where('vendor_id', app('vendor.context')->id())->where('status_service', true)->whereHas('categoryService', fn($query) => $query->whereIn('name', ['Klinik', 'Clinic'])))
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'duration']);
    }

    public function selectCustomer(int $userId): void
    {
        $customer = $this->customers->firstWhere('id', $userId);

        if (!$customer) {
            return;
        }

        $this->userId = $customer->id;
        $this->selectedCustomerName = $customer->name;
        $this->customerSearch = '';
    }

    public function clearCustomer(): void
    {
        $this->reset('userId', 'selectedCustomerName', 'customerSearch');
    }

    public function save(CreateGroomingBookingAction $action): void
    {
        $this->validate(
            [
                'userId' => ['required', 'integer'],
                'serviceItemId' => ['required', 'integer'],
                'date' => ['required', 'date', 'after_or_equal:today'],
                'time' => ['required', 'date_format:H:i'],
            ],
            [],
            [
                'userId' => 'pelanggan',
                'serviceItemId' => 'layanan',
                'date' => 'tanggal',
                'time' => 'jam',
            ],
        );

        try {
            $action->execute(app('vendor.context')->id(), $this->userId, $this->serviceItemId, $this->date, (int) substr($this->time, 0, 2) * 60 + (int) substr($this->time, 3, 2));
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return;
        }

        Flux::toast('Booking grooming berhasil dibuat dan langsung dikonfirmasi.', variant: 'success');
        $this->redirectRoute('vendor.admin.booking-grooming', navigate: true);
    }

    #[Computed]
    public function groomingServices(): Collection
    {
        return VendorServiceItem::query()
            ->whereHas('vendorService', fn($query) => $query->where('vendor_id', app('vendor.context')->id())->where('status_service', true)->whereHas('categoryService', fn($query) => $query->where('name', CategoryService::GROOMING)))
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'duration']);
    }
};
?>

<div class="mx-auto max-w-3xl space-y-6 py-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Tambah Booking Grooming</flux:heading>
            <flux:subheading>Booking manual untuk pelanggan melalui telepon atau walk-in.</flux:subheading>
        </div>
        <flux:button href="{{ route('vendor.admin.booking-grooming') }}" wire:navigate variant="ghost" icon="arrow-left">
            Kembali</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6 rounded-xl border border-zinc-200 bg-white p-5 shadow-sm sm:p-7">
        <flux:field>
            <flux:label>Pelanggan</flux:label>
            @if ($userId)
                <div
                    class="flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3">
                    <div>
                        <p class="font-medium text-zinc-900">{{ $selectedCustomerName }}</p>
                        <p class="text-sm text-zinc-600">Pelanggan terpilih</p>
                    </div>
                    <flux:button type="button" wire:click="clearCustomer" size="sm" variant="ghost">Ganti
                    </flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="customerSearch" icon="magnifying-glass"
                    placeholder="Cari nama, telepon, atau email pelanggan" autocomplete="off" />
                <flux:error name="userId" />
                @if (mb_strlen(trim($customerSearch)) >= 2)
                    <div class="mt-2 overflow-hidden rounded-lg border border-zinc-200 bg-white">
                        @forelse ($this->customers as $customer)
                            <button type="button" wire:click="selectCustomer({{ $customer->id }})"
                                class="flex w-full items-center justify-between gap-4 px-4 py-3 text-left hover:bg-zinc-50">
                                <span><span class="block font-medium text-zinc-900">{{ $customer->name }}</span><span
                                        class="block text-sm text-zinc-500">{{ $customer->phone_number ?: $customer->email }}</span></span>
                                <flux:icon name="chevron-right" class="size-4 text-zinc-400" />
                            </button>
                        @empty
                            <p class="px-4 py-3 text-sm text-zinc-500">Pelanggan tidak ditemukan.</p>
                        @endforelse
                    </div>
                @endif
            @endif
        </flux:field>

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:field>
                <flux:label>Layanan grooming</flux:label>
                <flux:select wire:model.live="serviceItemId">
                    <flux:select.option value="">Pilih layanan</flux:select.option>
                    @foreach ($this->groomingServices as $service)
                        <flux:select.option value="{{ $service->id }}">
                            {{ $service->name }} · Rp {{ number_format($service->price, 0, ',', '.') }} ·
                            {{ $service->duration }} menit
                        </flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="serviceItemId" />
            </flux:field>
            <flux:field>
                <flux:label>Tanggal</flux:label>
                <flux:input wire:model="date" type="date" min="{{ now()->toDateString() }}" />
                <flux:error name="date" />
            </flux:field>
        </div>

        <flux:field>
            <flux:label>Jam mulai</flux:label>
            <flux:input wire:model="time" type="time" />
            <flux:description>Pastikan sesuai jam operasional dan kapasitas layanan.</flux:description>
            <flux:error name="time" />
            <flux:error name="timeSlot" />
        </flux:field>

        <div class="flex justify-end gap-3 border-t border-zinc-200 pt-5">
            <flux:button href="{{ route('vendor.admin.booking-grooming') }}" wire:navigate variant="ghost">Batal
            </flux:button>
            <flux:button type="submit" variant="primary" icon="calendar-days" wire:loading.attr="disabled">Simpan
                booking</flux:button>
        </div>
    </form>
</div>
