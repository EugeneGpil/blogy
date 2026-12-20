{assign var="itemClass" value="article-card article-grid__item"}
{if $isSpare|default:false}
    {assign var="itemClass" value="$itemClass article-grid__item--spare"}
{/if}
<article class="{$itemClass}">
    {assign var="cover" value=$article->images->pickCover()}
    <a class="article-card__image-link" href="{article_url id=$article->id}">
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
                class="article-card__image"
                src="{$cover->path}"
                width="{$cover->width}"
                height="{$cover->height}"
                alt="{$article->title}"
                loading="lazy"
                decoding="async"
            >
        </picture>
    </a>
    <div class="article-card__body">
        <h3 class="article-card__title"><a class="article-card__title-link" href="{article_url id=$article->id}">{$article->title}</a></h3>
        <time class="article-card__date" datetime="{$article->publishedAt->format('Y-m-d')}">{$article->publishedAt->format('F j, Y')}</time>
        <p class="article-card__description">{$article->announce}</p>
        <a class="article-card__more" href="{article_url id=$article->id}">Continue Reading</a>
    </div>
</article>
