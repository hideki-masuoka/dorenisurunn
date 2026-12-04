<script lang="ts">
  import { parseTextWithLinks } from '../lib/linkify';

  interface Props {
    text: string;
    onOpenUrl?: (url: string) => void;
  }

  let { text, onOpenUrl }: Props = $props();
  let segments = $derived(parseTextWithLinks(text));

  function handleClick(event: MouseEvent, url: string): void {
    if (!onOpenUrl || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }

    event.preventDefault();
    onOpenUrl(url);
  }
</script>

{#each segments as segment, index (index)}
  {#if segment.type === 'link'}
    <a
      href={segment.value}
      target="_blank"
      rel="noopener noreferrer"
      class="inline-url"
      onclick={(e) => handleClick(e, segment.value)}
    >
      {segment.value}
    </a>
  {:else}
    {segment.value}
  {/if}
{/each}

<style>
  .inline-url {
    word-break: break-all;
    text-decoration: underline;
    text-underline-offset: 2px;
  }
</style>
