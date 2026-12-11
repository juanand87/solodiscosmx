<?php
return ['transport'=>env('SCRAPER_TRANSPORT','http'),
    'cli_php'=>env('SCRAPER_CLI_PHP'),
    'bsale_collections'=>['www.billboard.cl'=>['vinilos','cd']],
    'shopify_collections'=>['latiendanacional.cl'=>['vinilos','cds']],
    // Ballena returns nonterminal pages smaller than the requested limit of 100.
    'shopify_catalogs'=>['ballenarecords.com'=>['until_empty'=>true]],
    'woocommerce_catalogs'=>['99-records.com'=>[
        'page_size'=>20,
        'pages_per_batch'=>2,
        'batch_seconds'=>45,
        'page_pause_ms'=>1000,
    ],'tocadiscos.cl'=>[
        'page_size'=>10,
        'send_per_page'=>false,
        'pages_per_batch'=>50,
        'batch_seconds'=>90,
        'page_pause_ms'=>1000,
    ]],
    'woocommerce_endpoints'=>['puntomusical.cl'=>'/wp-json/wc/store/products'],
];
