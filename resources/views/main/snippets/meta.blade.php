@if(!empty($info))
@php
    $page = $info->pages ?? $info;
    $title = $page->seo_title ?? $page->title ?? ($info->title ?? '');
    $description = $page->seo_description ?? $page->description ?? ($info->description ?? '');
    $canonical = !empty($page->seo_alias_full) ? url($page->seo_alias_full) : url($info->seo_alias_full ?? '');
    $image = $page->image ?? ($info->image ?? '');
    $isHome = request()->path() === '/' || request()->path() === '';
    $share = \App\Support\Share\ShareMeta::build([
        'title' => $title,
        'description' => $description,
        'canonical' => $canonical,
        'image' => $image,
        'type' => $isHome ? 'website' : 'article',
        'locale' => 'vi_VN',
        'site_name' => 'Chuyến tàu văn học',
        'modified' => !empty($page->updated_at) ? date('c', strtotime($page->updated_at)) : '',
    ]);
@endphp
@include('share.meta', ['share' => $share])
@endif
