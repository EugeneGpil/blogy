<article class="article-card article-grid__item">
    {assign var="image" value=$article->images->mobileFallback|default:$article->images->desktopFallback}
    {if $image}
        <a class="article-card__image-link" href="/article?id={$article->id}">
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
                <img class="article-card__image" src="{$image->path}" width="{$image->width}" height="{$image->height}" alt="{$article->title}" loading="lazy" decoding="async">
            </picture>
        </a>
    {/if}
    <div class="article-card__body">
        <h3 class="article-card__title"><a class="article-card__title-link" href="/article?id={$article->id}">{$article->title}</a></h3>
        <time class="article-card__date" datetime="{$article->publishedAt->format('Y-m-d')}">{$article->publishedAt->format('F j, Y')}</time>
        <p class="article-card__description">{$article->announce}</p>
        <a class="article-card__more" href="/article?id={$article->id}">Continue Reading</a>
    </div>
</article>
