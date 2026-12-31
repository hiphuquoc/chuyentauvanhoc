@if(!empty($info))
@php
    $page = $info->pages ?? $info;
    $title = $page->seo_title ?? $page->title ?? ($info->title ?? '');
    $description = $page->seo_description ?? $page->description ?? ($info->description ?? '');
    $canonical = !empty($page->seo_alias_full) ? url($page->seo_alias_full) : url($info->seo_alias_full ?? '');
    $image = \App\Support\Share\ShareImage::from($page, $info);
    $isHome = request()->path() === '/' || request()->path() === '';
    $seoType = (string) ($info->type ?? $page->type ?? '');
    $share = \App\Support\Share\ShareMeta::build([
        'title' => $title,
        'description' => $description,
        'canonical' => $canonical,
        'image' => $image,
        'type' => $isHome ? 'website' : '',
        'seo_type' => $seoType !== '' ? $seoType : ($isHome ? 'home' : 'page_info'),
        'locale' => 'vi_VN',
        'site_name' => 'Chuyến tàu văn học',
        'published' => !empty($page->created_at) ? date('c', strtotime($page->created_at)) : (!empty($info->created_at) ? date('c', strtotime($info->created_at)) : ''),
        'modified' => !empty($page->updated_at) ? date('c', strtotime($page->updated_at)) : (!empty($info->updated_at) ? date('c', strtotime($info->updated_at)) : ''),
    ]);
@endphp
@include('share.meta', ['share' => $share])
@endif
