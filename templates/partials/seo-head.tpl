{assign var="seo" value=$page->seo}
{if $seo->description !== ''}
<meta name="description" content="{$seo->description}">
{/if}
<meta name="robots" content="{$seo->robots->value}">
{if $seo->canonicalUrl}
<link rel="canonical" href="{$seo->canonicalUrl}">
{/if}
{if $seo->prevUrl}
<link rel="prev" href="{$seo->prevUrl}">
{/if}
{if $seo->nextUrl}
<link rel="next" href="{$seo->nextUrl}">
{/if}
<meta property="og:site_name" content="Blogy">
<meta property="og:locale" content="en_US">
<meta property="og:type" content="{$seo->type->value}">
<meta property="og:title" content="{$seo->title}">
{if $seo->description !== ''}
<meta property="og:description" content="{$seo->description}">
{/if}
{if $seo->canonicalUrl}
<meta property="og:url" content="{$seo->canonicalUrl}">
{/if}
{if $seo->imageUrl}
<meta property="og:image" content="{$seo->imageUrl}">
{if $seo->imageWidth}
<meta property="og:image:width" content="{$seo->imageWidth}">
{/if}
{if $seo->imageHeight}
<meta property="og:image:height" content="{$seo->imageHeight}">
{/if}
<meta name="twitter:image" content="{$seo->imageUrl}">
{/if}
<meta name="twitter:card" content="{if $seo->imageUrl}summary_large_image{else}summary{/if}">
<meta name="twitter:title" content="{$seo->title}">
{if $seo->description !== ''}
<meta name="twitter:description" content="{$seo->description}">
{/if}
{json_ld schema=$seo->schema}
