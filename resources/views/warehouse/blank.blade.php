@extends('./layout/main')

{{-- ระบบคลังสินค้า — หน้าเปล่ารอพัฒนา (ใช้ร่วมทุกเมนูของ WH-คลังสินค้า) — 21/12/2569
     ข้อมูลหน้ามาจาก WarehouseController::PAGES --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row">
            <div class="col-12">
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="small text-muted mb-1">
                            WH-คลังสินค้า
                            @if (!empty($page['group']))
                                <i class="ti ti-chevron-right"></i> {{ $page['group'] }}
                            @endif
                        </div>
                        <h3 class="mb-1"><i class="ti {{ $page['icon'] }} text-primary"></i> {{ $page['title'] }}</h3>
                        <p class="text-muted mb-0">{{ $page['desc'] }}</p>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="ti ti-tools text-warning" style="font-size: 3rem;"></i>
                        <h4 class="mt-3 mb-1">หน้านี้อยู่ระหว่างพัฒนา</h4>
                        <p class="text-muted mb-4">ยังไม่มีข้อมูลให้ใช้งาน</p>

                        @if (!empty($page['plan']))
                            <div class="d-inline-block text-start border rounded p-3" style="min-width: 320px;">
                                <div class="fw-semibold mb-2">สิ่งที่จะมีในหน้านี้</div>
                                <ul class="mb-0 ps-3">
                                    @foreach ($page['plan'] as $item)
                                        <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
