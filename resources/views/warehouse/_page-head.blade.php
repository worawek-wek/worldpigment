{{-- หัวหน้าของหน้าคลังสินค้า — $page มาจาก WarehouseController::PAGES (22/12/2569) --}}
<div class="card mb-4">
    <div class="card-body">
        <div class="small text-muted mb-1">WH-คลังสินค้า <i class="ti ti-chevron-right"></i> {{ $page['group'] }}</div>
        <h3 class="mb-1"><i class="ti {{ $page['icon'] }} text-primary"></i> {{ $page['title'] }}</h3>
        <p class="text-muted mb-0">{{ $page['desc'] }}</p>
    </div>
</div>
