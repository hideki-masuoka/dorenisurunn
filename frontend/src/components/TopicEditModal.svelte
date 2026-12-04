<script lang="ts">
  import { updateTopic, type ImageEditAction } from '../lib/api';
  import { compressImageFile } from '../lib/imageProcessor';
  import type { Topic } from '../types';

  interface Props {
    topic: Topic | null;
    onClose: () => void;
    onSaved: (updated: Topic) => void;
  }

  let { topic, onClose, onSaved }: Props = $props();

  let title = $state('');
  let description = $state('');
  let imageAction = $state<ImageEditAction>('keep');
  let replacementDataUrl = $state<string | null>(null);
  let imageProcessing = $state(false);
  let submitting = $state(false);
  let errorMessage = $state('');

  $effect(() => {
    if (topic) {
      title = topic.title;
      description = topic.description;
      imageAction = 'keep';
      replacementDataUrl = null;
      errorMessage = '';
    }
  });

  async function handleFileChange(event: Event): Promise<void> {
    const input = event.currentTarget as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) {
      return;
    }

    errorMessage = '';
    imageProcessing = true;
    try {
      replacementDataUrl = await compressImageFile(file);
      imageAction = 'replace';
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : '画像の読み込みに失敗しました。';
    } finally {
      imageProcessing = false;
    }
  }

  async function handleSubmit(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    if (!topic) {
      return;
    }

    errorMessage = '';
    if (title.trim() === '') {
      errorMessage = '話題のタイトルを入力してください。';
      return;
    }

    submitting = true;
    try {
      const updated = await updateTopic(topic.themeId, topic.id, {
        title,
        description,
        imageAction,
        imageDataUrl: imageAction === 'replace' ? replacementDataUrl : null,
      });
      onSaved(updated);
      onClose();
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : '話題の更新に失敗しました。';
    } finally {
      submitting = false;
    }
  }
</script>

{#if topic}
  <div class="backdrop" role="presentation" onclick={onClose}>
    <div
      class="modal card"
      role="dialog"
      aria-modal="true"
      aria-labelledby="edit-topic-title"
      tabindex="-1"
      onclick={(e) => e.stopPropagation()}
      onkeydown={(e) => e.key === 'Escape' && onClose()}
    >
      <div class="modal-header">
        <h2 id="edit-topic-title">話題を編集する</h2>
        <button type="button" class="btn btn-secondary btn-sm" onclick={onClose}>閉じる</button>
      </div>

      {#if errorMessage}
        <div class="error-banner" role="alert">{errorMessage}</div>
      {/if}

      <form onsubmit={handleSubmit}>
        <div class="field">
          <label for="edit-title">話題のタイトル *</label>
          <input id="edit-title" type="text" maxlength="120" bind:value={title} required />
        </div>

        <div class="field">
          <label for="edit-desc">詳細メモ（任意）</label>
          <textarea id="edit-desc" rows="3" maxlength="1000" bind:value={description}></textarea>
        </div>

        <div class="field">
          <label for="edit-image">画像（任意・1枚まで）</label>

          {#if imageAction === 'replace' && replacementDataUrl}
            <div class="img-preview-row">
              <img src={replacementDataUrl} alt="差し替え後の画像プレビュー" class="preview-img" />
              <button
                type="button"
                class="btn btn-secondary btn-sm"
                onclick={() => {
                  replacementDataUrl = null;
                  imageAction = 'keep';
                }}
              >
                差し替えを取り消す
              </button>
            </div>
          {:else if imageAction === 'remove'}
            <div class="removed-notice">
              <span>保存時に画像は削除されます</span>
              <button
                type="button"
                class="btn btn-secondary btn-sm"
                onclick={() => (imageAction = 'keep')}
              >
                元に戻す
              </button>
            </div>
          {:else if topic.imageUrl}
            <div class="img-preview-row">
              <img src={topic.imageUrl} alt="現在の画像" class="preview-img" />
              <button
                type="button"
                class="btn btn-danger btn-sm"
                onclick={() => (imageAction = 'remove')}
              >
                画像を削除
              </button>
            </div>
          {/if}

          <input
            id="edit-image"
            type="file"
            accept="image/jpeg,image/png,image/webp,image/gif"
            onchange={handleFileChange}
          />
          {#if imageProcessing}
            <p class="processing-note">画像を圧縮中...</p>
          {/if}
        </div>

        <div class="modal-actions">
          <button type="button" class="btn btn-secondary" onclick={onClose}>キャンセル</button>
          <button type="submit" class="btn btn-primary" disabled={submitting || imageProcessing}>
            {submitting ? '保存中...' : '変更を保存'}
          </button>
        </div>
      </form>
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
    z-index: 55;
  }

  .modal {
    width: 100%;
    max-width: 520px;
    max-height: 90vh;
    overflow-y: auto;
  }

  .modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.9rem;
  }

  .modal-header h2 {
    margin: 0;
    font-size: 1.15rem;
  }

  .img-preview-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 0.5rem;
  }

  .preview-img {
    width: 96px;
    height: 64px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid var(--border);
  }

  .removed-notice {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.5rem 0.75rem;
    background: var(--surface-muted);
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 0.85rem;
    color: var(--text-muted);
    margin-bottom: 0.5rem;
  }

  .processing-note {
    margin: 0.25rem 0 0;
    font-size: 0.82rem;
    color: var(--text-muted);
  }

  .modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.5rem;
    margin-top: 1rem;
  }

  .btn-sm {
    padding: 0.32rem 0.65rem;
    font-size: 0.82rem;
  }
</style>
