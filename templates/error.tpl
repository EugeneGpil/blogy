{extends file="layout.tpl"}
{block name="title"}{$page->heading} - Blogy{/block}
{block name="content"}
    <section class="error-page">
        <p class="error-page__status">{$page->status}</p>
        <h1 class="error-page__heading">{$page->heading}</h1>
        {if $page->detail !== ''}
            <p class="error-page__detail">{$page->detail}</p>
        {/if}
        <a class="error-page__link" href="{home_url}">Back to the home page</a>
    </section>
{/block}
