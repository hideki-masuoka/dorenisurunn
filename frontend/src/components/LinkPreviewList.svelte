<script lang="ts">
  import { SvelteMap } from 'svelte/reactivity';
  import { fetchLinkPreview } from '../lib/api';
  import type { LinkPreview } from '../types';

  interface Props {
    urls: string[];
    onOpenUrl?: (url: string, title?: string) => void;
  }

  let { urls, onOpenUrl }: Props = $props();
  let previews = new SvelteMap<string, LinkPreview | 'loading' | 'failed'>();

  function handleClick(event: MouseEvent, url: string, title?: string): void {
    if (!onOpenUrl || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }

    event.preventDefault();
    onOpenUrl(url, title);
  }

  function hostOf(url: string): string {
    try {
      return new URL(url).hostname;
    } catch {
      return url;
    }
  }

  $effect(() => {
    for (const url of urls) {
      if (previews.has(url)) {
        continue;
      }

      previews.set(url, 'loading');
      fetchLinkPreview(url)
        .then((data) => {
          previews.set(url, data);
        })
        .catch(() => {
          previews.set(url, 'failed');
        });
    }
  });
</script>

{#if urls.length > 0}
  <div class="preview-stack" aria-label="リンクプレビュー">
    {#each urls as url (url)}
      {@const state = previews.get(url)}
      {#if state && state !== 'loading' && state !== 'failed'}
        <a
          href={url}
          target="_blank"
          rel="noopener noreferrer"
          class="ogp-card"
          onclick={(e) => handleClick(e, url, state.title)}
        >
          <div class="ogp-body">
            <span class="ogp-site">{state.siteName}</span>
            <strong class="ogp-title">{state.title}</strong>
            {#if state.description}
              <p class="ogp-desc">{state.description}</p>
            {/if}
          </div>
          {#if state.imageUrl}
            <div class="ogp-thumb-wrap">
              <img src={state.imageUrl} alt={state.title} class="ogp-thumb" loading="lazy" />
            </div>
          {/if}
        </a>
      {:else}
        <a
          href={url}
          target="_blank"
          rel="noopener noreferrer"
          class="ogp-card ogp-fallback"
          onclick={(e) => handleClick(e, url, hostOf(url))}
        >
          <div class="ogp-body">
            <span class="ogp-site">{hostOf(url)}</span>
            <strong class="ogp-title">{url}</strong>
          </div>
        </a>
      {/if}
    {/each}
  </div>
{/if}

<style>
  .preview-stack {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    margin: 0 0 1.15rem;
  }

  .ogp-card {
    display: flex;
    align-items: stretch;
    justify-content: space-between;
    border: 1px solid var(--border-strong);
    border-radius: 6px;
    background: var(--surface-muted);
    color: var(--text);
    overflow: hidden;
    text-decoration: none;
    transition: border-color 0.14s ease;
  }

  .ogp-card:hover {
    border-color: var(--primary);
    text-decoration: none;
  }

  .ogp-body {
    flex: 1;
    min-width: 0;
    padding: 0.7rem 0.85rem;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
  }

  .ogp-site {
    font-family: var(--font-mono);
    font-size: 0.74rem;
    color: var(--text-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .ogp-title {
    font-size: 0.94rem;
    line-height: 1.35;
    color: var(--text);
    display: -webkit-box;
    line-clamp: 2;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .ogp-desc {
    margin: 0.1rem 0 0;
    font-size: 0.82rem;
    color: var(--text-muted);
    display: -webkit-box;
    line-clamp: 2;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .ogp-thumb-wrap {
    width: 132px;
    flex-shrink: 0;
    border-left: 1px solid var(--border);
    background: #ffffff;
  }

  .ogp-thumb {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    min-height: 84px;
    max-height: 112px;
  }

  .ogp-fallback .ogp-title {
    font-size: 0.86rem;
    word-break: break-all;
  }

  @media (max-width: 520px) {
    .ogp-card {
      flex-direction: column-reverse;
    }

    .ogp-thumb-wrap {
      width: 100%;
      border-left: none;
      border-bottom: 1px solid var(--border);
    }

    .ogp-thumb {
      max-height: 160px;
    }
  }
</style>
