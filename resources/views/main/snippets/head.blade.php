<meta name="robots" content="{{ request()->attributes->get('share_robots', 'index,follow') }}">
<meta name="fragment" content="!"/>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width,initial-scale=1.0,user-scalable=0,minimal-ui">
<meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
<!-- DMCA -->
<meta name='dmca-site-verification' content='eGZkK0JMS0pRTzNLbVlUVHU4bkhhWjAyRGpJbUtuREp5WW8rYzdOU29IRT01' />

<link rel="shortcut icon" type="image/x-icon" href="{{ asset('/images/favicon.jpg') }}">

<!-- BEGIN: Custom CSS -->
<link rel="stylesheet" type="text/css" href="{{ asset('/sources/main/style.css') }}?v={{ time() }}">
<!-- END: Custom CSS -->

<!-- BEGIN: FONT AWESOME -->
<link rel="stylesheet" type="text/css" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
<!-- END: FONT AWESOME -->

<!-- BEGIN: SLICK -->
<link rel="stylesheet" type="text/css" href="//cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.css"/>
<!-- END: SLICK -->

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">

<!-- BEGIN: Jquery -->
<script src="http://ajax.googleapis.com/ajax/libs/jquery/1.7.1/jquery.min.js" type="text/javascript"></script>
<!-- END: Jquery -->

<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-GXJHV98PET"></script>
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
    gtag('config', 'G-GXJHV98PET');
</script>

<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2202861019254662"
     crossorigin="anonymous"></script>

@stack('meta-info')

@stack('meta-schema')