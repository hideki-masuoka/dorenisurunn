<script lang="ts">
  import Icon from './Icon.svelte';

  interface Props {
    open: boolean;
    src: string;
    alt: string;
    onClose: () => void;
  }

  let { open, src, alt, onClose }: Props = $props();
</script>

{#if open}
  <div class="lightbox-backdrop" role="presentation" onclick={onClose}>
    <div
      class="lightbox-dialog"
      role="dialog"
      aria-modal="true"
      aria-label={`${alt} の拡大表示`}
      tabindex="-1"
      onclick={(e) => e.stopPropagation()}
      onkeydown={(e) => e.key === 'Escape' && onClose()}
    >
      <button type="button" class="close-btn" onclick={onClose} aria-label="拡大表示を閉じる">
        <Icon name="close" size={16} />
        <span>閉じる</span>
      </button>
      <img {src} {alt} class="lightbox-image" />
    </div>
  </div>
{/if}

<style>
  .lightbox-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.8);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    z-index: 60;
  }

  .lightbox-dialog {
    position: relative;
    max-width: min(92vw, 900px);
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;
  }

  .close-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    background: rgba(255, 255, 255, 0.95);
    color: var(--text);
    border: 1px solid var(--border-strong);
    border-radius: 6px;
    padding: 0.4rem 0.85rem;
    font-weight: 600;
    cursor: pointer;
  }

  .lightbox-image {
    max-width: 100%;
    max-height: calc(90vh - 3rem);
    border-radius: 10px;
    background: #ffffff;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
    object-fit: contain;
  }
</style>
