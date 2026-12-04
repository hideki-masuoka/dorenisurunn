<script lang="ts">
  import QRCode from 'qrcode';

  interface Props {
    open: boolean;
    url: string;
    themeTitle: string;
    onClose: () => void;
  }

  let { open, url, themeTitle, onClose }: Props = $props();
  let qrDataUrl = $state('');
  let copied = $state(false);

  $effect(() => {
    if (!open || !url) {
      return;
    }

    let cancelled = false;
    QRCode.toString(url, { type: 'svg', margin: 2, width: 220 })
      .then((svg) => {
        if (!cancelled) {
          qrDataUrl = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
        }
      })
      .catch(() => {
        if (!cancelled) {
          qrDataUrl = '';
        }
      });

    return () => {
      cancelled = true;
    };
  });

  async function copyUrl(): Promise<void> {
    try {
      await navigator.clipboard.writeText(url);
      copied = true;
      setTimeout(() => {
        copied = false;
      }, 2000);
    } catch {
      copied = false;
    }
  }
</script>

{#if open}
  <div class="backdrop" role="presentation" onclick={onClose}>
    <div
      class="modal card"
      role="dialog"
      aria-modal="true"
      aria-labelledby="qr-modal-title"
      tabindex="-1"
      onclick={(e) => e.stopPropagation()}
      onkeydown={(e) => e.key === 'Escape' && onClose()}
    >
      <div class="modal-header">
        <h2 id="qr-modal-title">QRコードでシェア</h2>
        <button type="button" class="btn btn-secondary" onclick={onClose} aria-label="閉じる">
          閉じる
        </button>
      </div>

      <p class="theme-name">{themeTitle}</p>

      <div class="qr-box">
        {#if qrDataUrl}
          <img src={qrDataUrl} alt={`${themeTitle} のQRコード`} width="220" height="220" />
        {:else}
          <p>QRコードを生成中...</p>
        {/if}
      </div>

      <div class="url-row">
        <input type="text" readonly value={url} aria-label="共有URL" />
        <button type="button" class="btn btn-primary" onclick={copyUrl}>
          {copied ? 'コピーしました' : 'URLをコピー'}
        </button>
      </div>
    </div>
  </div>
{/if}

<style>
  .backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    z-index: 50;
  }

  .modal {
    width: 100%;
    max-width: 420px;
  }

  .modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.75rem;
  }

  .modal-header h2 {
    margin: 0;
    font-size: 1.1rem;
  }

  .theme-name {
    margin: 0 0 1rem;
    color: var(--text-muted);
    font-size: 0.92rem;
  }

  .qr-box {
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 220px;
    padding: 0.75rem;
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: 10px;
    margin-bottom: 1rem;
  }

  .url-row {
    display: flex;
    gap: 0.5rem;
  }

  .url-row input {
    flex: 1;
    min-width: 0;
    padding: 0.5rem 0.65rem;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 0.85rem;
    background: var(--surface-muted);
  }
</style>
