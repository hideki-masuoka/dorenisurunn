<script lang="ts">
  import Icon from './Icon.svelte';

  interface Props {
    open: boolean;
    url: string;
    title: string;
    onClose: () => void;
  }

  let { open, url, title, onClose }: Props = $props();
</script>

{#if open && url}
  <div class="backdrop" role="presentation" onclick={onClose}>
    <div
      class="modal card"
      role="dialog"
      aria-modal="true"
      aria-label={title || 'リンク先プレビュー'}
      tabindex="-1"
      onclick={(e) => e.stopPropagation()}
      onkeydown={(e) => e.key === 'Escape' && onClose()}
    >
      <div class="modal-header">
        <div class="title-wrap">
          <h2>{title || 'リンク先プレビュー'}</h2>
          <span class="url-text">{url}</span>
        </div>

        <div class="header-actions">
          <a href={url} target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
            新しいタブで開く
          </a>
          <button
            type="button"
            class="btn btn-secondary btn-sm"
            onclick={onClose}
            aria-label="モーダルを閉じる"
          >
            <Icon name="close" size={15} />
            <span>閉じる</span>
          </button>
        </div>
      </div>

      <p class="frame-note">
        外部サイト側の制限により画面が表示されない場合は「新しいタブで開く」をご利用ください。
      </p>

      <div class="frame-wrap">
        <iframe
          src={url}
          title={title || url}
          class="preview-frame"
          sandbox="allow-scripts allow-same-origin allow-forms allow-popups"
          referrerpolicy="no-referrer"
        ></iframe>
      </div>
    </div>
  </div>
{/if}

<style>
  .backdrop {
    position: fixed;
    inset: 0;
    background: rgba(28, 25, 23, 0.65);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    z-index: 65;
  }

  .modal {
    width: min(94vw, 1080px);
    height: min(88vh, 820px);
    display: flex;
    flex-direction: column;
    padding: 1rem 1.1rem;
  }

  .modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    margin-bottom: 0.55rem;
  }

  .title-wrap {
    flex: 1;
    min-width: 0;
  }

  .title-wrap h2 {
    margin: 0;
    font-size: 1.05rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .url-text {
    display: block;
    font-family: var(--font-mono);
    font-size: 0.76rem;
    color: var(--text-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .header-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-shrink: 0;
  }

  .btn-sm {
    padding: 0.35rem 0.75rem;
    font-size: 0.84rem;
  }

  .frame-note {
    margin: 0 0 0.6rem;
    font-size: 0.8rem;
    color: var(--text-muted);
  }

  .frame-wrap {
    flex: 1;
    min-height: 0;
    border: 1px solid var(--border-strong);
    border-radius: 6px;
    overflow: hidden;
    background: #ffffff;
  }

  .preview-frame {
    width: 100%;
    height: 100%;
    border: none;
    display: block;
  }
</style>
