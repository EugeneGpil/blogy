<picture>
    {if $article->images->desktopModern}
        <source srcset="{$article->images->desktopModern->path}" type="image/webp" media="(min-width: 992px)">
    {/if}
    {if $article->images->desktopFallback}
        <source srcset="{$article->images->desktopFallback->path}" type="image/jpeg" media="(min-width: 992px)">
    {/if}
    {if $article->images->mobileModern}
        <source srcset="{$article->images->mobileModern->path}" type="image/webp">
    {/if}
    <img
        class="{$imageClass}"
        src="{$cover->path}"
        width="{$cover->width}"
        height="{$cover->height}"
        alt="{$article->title}"
        {if $loading|default:false}loading="{$loading}"
        {/if}decoding="async"
    >
</picture>
