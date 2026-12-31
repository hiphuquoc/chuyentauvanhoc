<title>{{ $share['title'] }}</title>
<meta name="description" content="{{ $share['description'] }}" />
@if($share['canonical_tag'] ?? true)
<link rel="canonical" href="{{ $share['canonical'] }}" />
@endif
<meta property="og:locale" content="{{ $share['locale'] }}" />
<meta property="og:title" content="{{ $share['title'] }}" />
<meta property="og:description" content="{{ $share['description'] }}" />
<meta property="og:url" content="{{ $share['canonical'] }}" />
<meta property="og:site_name" content="{{ $share['site_name'] }}" />
<meta property="og:type" content="{{ $share['type'] }}" />
<meta property="og:image" content="{{ $share['image'] }}" />
<meta property="og:image:secure_url" content="{{ $share['image'] }}" />
<meta property="og:image:type" content="image/jpeg" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:image:alt" content="{{ $share['title'] }}" />
@if(!empty($share['published']))
<meta property="article:published_time" content="{{ $share['published'] }}" />
@endif
@if(!empty($share['modified']))
<meta property="article:modified_time" content="{{ $share['modified'] }}" />
@endif
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="{{ $share['title'] }}" />
<meta name="twitter:description" content="{{ $share['description'] }}" />
<meta name="twitter:image" content="{{ $share['image'] }}" />
@if(!empty($share['twitter_creator']))
<meta name="twitter:creator" content="{{ $share['twitter_creator'] }}" />
@endif
