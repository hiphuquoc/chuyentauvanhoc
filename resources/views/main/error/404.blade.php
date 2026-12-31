@extends('layouts.main')
@push('meta-info')
    @php
        $share = \App\Support\Share\ShareMeta::build([
            'title' => 'Không tìm thấy trang | Chuyến tàu Văn học',
            'description' => 'Đường dẫn này không còn hoặc chưa từng tồn tại trên Chuyến tàu Văn học.',
            'canonical' => url()->current(),
            'image' => '',
            'type' => 'website',
            'locale' => 'vi_VN',
            'site_name' => 'Chuyến tàu văn học',
        ]);
    @endphp
    @include('share.meta', ['share' => $share])
@endpush
@section('content')
    
    <div class="errorBox">
        <div class="container">
            <h1 class="zoom-area titlePage">Lỗi tải trang... Trang này không tồn tại!</h1>
            <section class="error-container">
                <span class="four"><span class="screen-reader-text">4</span></span>
                <span class="zero"><span class="screen-reader-text">0</span></span>
                <span class="four"><span class="screen-reader-text">4</span></span>
            </section>
            <div class="link-container">
                <a href="/" class="more-link"><i class="fa-solid fa-angles-left"></i>Quay lại trang chủ</a>
            </div>
        </div>
    </div>
@endsection
@push('scripts-custom')
    
@endpush