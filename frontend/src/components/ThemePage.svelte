<script lang="ts">
  import { onMount, untrack } from 'svelte';
  import {
    createTopic,
    deleteTopic,
    fetchThemeBoard,
    likeTopic,
    updateTopicStatus,
  } from '../lib/api';
  import { getNickname, recordRecentTheme, saveNickname } from '../lib/storage';
  import { compressImageFile } from '../lib/imageProcessor';
  import {
    buildShareUrl,
    buildTopicLink,
    generateQrDataUrl,
    readInitialProjectorMode,
    splitFocusedTopics,
    syncProjectorQueryParam,
  } from '../lib/projector';
  import {
    STATUS_LABELS,
    filterAndSortTopics,
    formatDateTime,
    type SortOrder,
    type StatusFilter,
  } from '../lib/topicHelpers';
  import type { Theme, Topic, TopicStatus } from '../types';
  import Icon from './Icon.svelte';
  import LinkifiedText from './LinkifiedText.svelte';
  import LinkPreviewModal from './LinkPreviewModal.svelte';
  import QrShareModal from './QrShareModal.svelte';
  import TopicEditModal from './TopicEditModal.svelte';

  interface Props {
    initialTheme: Theme;
    initialTopics: Topic[];
  }

  let { initialTheme, initialTopics }: Props = $props();

  let theme = $state<Theme>(untrack(() => initialTheme));
  let topics = $state<Topic[]>(untrack(() => initialTopics));
  let statusFilter = $state<StatusFilter>('all');
  let sortOrder = $state<SortOrder>('likes');
  let qrOpen = $state(false);
  let projectorMode = $state(readInitialProjectorMode());
  let projectorColumns = $state<3 | 4 | 5>(3);
  let miniQrDataUrl = $state('');
  let refreshing = $state(false);

  let newTitle = $state('');
  let newDescription = $state('');
  let newAuthorName = $state(getNickname());
  let newImageDataUrl = $state<string | null>(null);
  let imageProcessing = $state(false);
  let isDraggingImage = $state(false);
  let fileInputEl: HTMLInputElement | undefined = $state();
  let linkModal = $state<{ url: string; title: string } | null>(null);
  let editingTopic = $state<Topic | null>(null);
  let submitting = $state(false);
  let errorMessage = $state('');
  let boardGeneration = 0;

  let shareUrl = $derived(
    buildShareUrl(typeof window !== 'undefined' ? window.location.href : `/themes/${theme.id}`),
  );
  let visibleTopics = $derived(filterAndSortTopics(topics, statusFilter, sortOrder));
  let topicGroups = $derived(
    projectorMode
      ? splitFocusedTopics(visibleTopics)
      : { focused: [] as Topic[], others: visibleTopics },
  );

  $effect(() => {
    if (!projectorMode || !shareUrl) {
      return;
    }

    let cancelled = false;
    generateQrDataUrl(shareUrl, 120)
      .then((dataUrl) => {
        if (!cancelled) {
          miniQrDataUrl = dataUrl;
        }
      })
      .catch(() => {
        if (!cancelled) {
          miniQrDataUrl = '';
        }
      });

    return () => {
      cancelled = true;
    };
  });

  function toggleProjectorMode(): void {
    projectorMode = !projectorMode;
    syncProjectorQueryParam(projectorMode);
  }

  async function refreshBoard(): Promise<void> {
    const gen = ++boardGeneration;
    refreshing = true;
    try {
      const data = await fetchThemeBoard(theme.id);
      if (gen !== boardGeneration) {
        return;
      }
      theme = data.theme;
      topics = data.topics;
    } catch {
      // ポーリング中の瞬間エラーは無視して次回に再試行する
    } finally {
      if (gen === boardGeneration) {
        refreshing = false;
      }
    }
  }

  onMount(() => {
    recordRecentTheme({ id: theme.id, title: theme.title });
    void refreshBoard();

    const timer = window.setInterval(() => {
      void refreshBoard();
    }, 8000);

    return () => {
      window.clearInterval(timer);
    };
  });

  async function handleAddTopic(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    errorMessage = '';

    if (newTitle.trim() === '') {
      errorMessage = '話題のタイトルを入力してください。';
      return;
    }

    submitting = true;
    boardGeneration++;
    try {
      saveNickname(newAuthorName);
      const created = await createTopic(theme.id, {
        title: newTitle,
        description: newDescription,
        authorName: newAuthorName,
        imageDataUrl: newImageDataUrl,
      });
      topics = [created, ...topics];
      newTitle = '';
      newDescription = '';
      clearSelectedImage();
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : '話題の登録に失敗しました。';
    } finally {
      submitting = false;
    }
  }

  async function processSelectedFile(file: File | undefined): Promise<void> {
    if (!file) {
      return;
    }

    errorMessage = '';
    imageProcessing = true;
    try {
      newImageDataUrl = await compressImageFile(file);
    } catch (error) {
      newImageDataUrl = null;
      errorMessage = error instanceof Error ? error.message : '画像の読み込みに失敗しました。';
    } finally {
      imageProcessing = false;
    }
  }

  function clearSelectedImage(): void {
    newImageDataUrl = null;
    if (fileInputEl) {
      fileInputEl.value = '';
    }
  }

  function handleFileChange(event: Event): void {
    const input = event.currentTarget as HTMLInputElement;
    void processSelectedFile(input.files?.[0]);
  }

  function handleDrop(event: DragEvent): void {
    event.preventDefault();
    isDraggingImage = false;
    void processSelectedFile(event.dataTransfer?.files?.[0]);
  }

  async function handleLike(topicId: string): Promise<void> {
    // 拍手型リアクションは即座に体感反映させる
    boardGeneration++;
    topics = topics.map((t) => (t.id === topicId ? { ...t, likesCount: t.likesCount + 1 } : t));
    try {
      const updated = await likeTopic(theme.id, topicId);
      topics = topics.map((t) => (t.id === topicId ? updated : t));
    } catch {
      void refreshBoard();
    }
  }

  async function handleStatusChange(topicId: string, nextStatus: TopicStatus): Promise<void> {
    boardGeneration++;
    try {
      const updated = await updateTopicStatus(theme.id, topicId, nextStatus);
      topics = topics.map((t) => (t.id === topicId ? updated : t));
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : 'ステータス更新に失敗しました。';
    }
  }

  async function handleDelete(topicId: string): Promise<void> {
    boardGeneration++;
    try {
      await deleteTopic(theme.id, topicId);
      topics = topics.filter((t) => t.id !== topicId);
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : '削除に失敗しました。';
    }
  }
</script>

<main class="container container-wide" class:projector-mode={projectorMode}>
  <nav class="top-nav">
    <a href="/">← トップへ戻る</a>
    <div class="nav-actions">
      <button
        type="button"
        class="btn"
        class:btn-primary={projectorMode}
        class:btn-secondary={!projectorMode}
        aria-pressed={projectorMode}
        onclick={toggleProjectorMode}
      >
        <Icon name="projector" size={16} />
        <span>{projectorMode ? '通常表示に戻す' : 'プロジェクタ表示'}</span>
      </button>
      <button type="button" class="btn btn-secondary" onclick={refreshBoard} disabled={refreshing}>
        <Icon name="refresh" size={15} />
        <span>{refreshing ? '更新中...' : '最新に更新'}</span>
      </button>
      <button type="button" class="btn btn-primary" onclick={() => (qrOpen = true)}>
        <Icon name="qr" size={16} />
        <span>QRコードでシェア</span>
      </button>
    </div>
  </nav>

  <header class="card theme-header" class:theme-header-projector={projectorMode}>
    <div class="theme-header-main">
      <h1>{theme.title}</h1>
      {#if theme.description}
        <p class="theme-desc">{theme.description}</p>
      {/if}
      <p class="poll-note">8秒ごとに自動更新中・イイネは何回でも押せます</p>
    </div>

    {#if projectorMode && miniQrDataUrl}
      <button
        type="button"
        class="mini-qr-btn"
        onclick={() => (qrOpen = true)}
        aria-label="参加用QRコードを拡大表示"
      >
        <img src={miniQrDataUrl} alt="参加用QRコード" width="108" height="108" />
        <span>スキャンして参加</span>
      </button>
    {/if}
  </header>

  <section class="controls">
    <div class="filter-tabs" role="tablist" aria-label="ステータスフィルタ">
      {#each [['all', 'すべて'], ['pending', '未議論'], ['discussing', '話し中'], ['done', '完了']] as const as [value, label] (value)}
        <button
          type="button"
          role="tab"
          aria-selected={statusFilter === value}
          class="tab-btn"
          class:active={statusFilter === value}
          onclick={() => (statusFilter = value)}
        >
          {label}
        </button>
      {/each}
    </div>

    <div class="right-controls">
      {#if projectorMode}
        <div class="col-switcher" role="group" aria-label="プロジェクタ表示の列数">
          <span class="col-label">列数:</span>
          {#each [3, 4, 5] as const as cols (cols)}
            <button
              type="button"
              class="col-btn"
              class:active={projectorColumns === cols}
              aria-pressed={projectorColumns === cols}
              onclick={() => (projectorColumns = cols)}
            >
              {cols}列
            </button>
          {/each}
        </div>
      {/if}

      <div class="sort-box">
        <label for="sort-select">並び順:</label>
        <select id="sort-select" bind:value={sortOrder}>
          <option value="likes">イイネが多い順</option>
          <option value="newest">新着順</option>
        </select>
      </div>
    </div>
  </section>

  {#snippet topicCard(topic: Topic, focused: boolean)}
    <li
      class="card topic-card"
      class:is-discussing={topic.status === 'discussing'}
      class:focused-card={focused}
    >
      {#if topic.imageUrl}
        <div class="topic-thumb-wrap">
          <a
            href={buildTopicLink(theme.id, topic.id, projectorMode)}
            class="thumb-link"
            aria-label={`${topic.title} の詳細を開く`}
          >
            <img
              src={topic.imageUrl}
              alt={`${topic.title} の添付画像`}
              class="topic-thumb"
              loading="lazy"
            />
          </a>
        </div>
      {/if}

      <div class="topic-body">
        <div class="topic-meta">
          <span class={`status-pill status-${topic.status}`}>
            {STATUS_LABELS[topic.status]}
          </span>
          <span class="author">{topic.authorName || '匿名'}</span>
          <span class="date">{formatDateTime(topic.createdAt)}</span>
        </div>

        <h3 class="topic-title">
          <a href={buildTopicLink(theme.id, topic.id, projectorMode)}>
            {topic.title}
          </a>
        </h3>

        {#if topic.description}
          <p class="topic-desc">
            <LinkifiedText
              text={topic.description}
              onOpenUrl={(url) => (linkModal = { url, title: url })}
            />
          </p>
        {/if}

        <div class="topic-footer">
          <div class="footer-primary">
            <button
              type="button"
              class="like-btn"
              onclick={() => handleLike(topic.id)}
              aria-label={`${topic.title} にイイネする（現在 ${topic.likesCount} 件）`}
            >
              <Icon name="thumb" size={16} />
              <span class="like-count">{topic.likesCount}</span>
            </button>

            <a class="comment-link" href={buildTopicLink(theme.id, topic.id, projectorMode)}>
              <Icon name="comment" size={15} />
              <span class="comment-count">{topic.commentsCount}</span>
              <span>詳細</span>
            </a>
          </div>

          <div class="topic-actions">
            <select
              aria-label={`${topic.title} のステータス`}
              value={topic.status}
              onchange={(e) =>
                handleStatusChange(
                  topic.id,
                  (e.currentTarget as HTMLSelectElement).value as TopicStatus,
                )}
            >
              <option value="pending">未議論</option>
              <option value="discussing">話し中</option>
              <option value="done">完了</option>
            </select>

            {#if topic.isOwner && !projectorMode}
              <button
                type="button"
                class="btn btn-secondary btn-sm"
                onclick={() => (editingTopic = topic)}
              >
                <Icon name="edit" size={14} />
                <span>編集</span>
              </button>
              <button
                type="button"
                class="btn btn-danger btn-sm"
                onclick={() => handleDelete(topic.id)}
              >
                <Icon name="trash" size={14} />
                <span>削除</span>
              </button>
            {/if}
          </div>
        </div>
      </div>
    </li>
  {/snippet}

  {#if visibleTopics.length === 0}
    <div class="card empty-state">
      <p>表示できる話題がまだありません。最初の話題を追加してみましょう！</p>
    </div>
  {:else}
    {#if projectorMode && topicGroups.focused.length > 0}
      <section class="focused-section" aria-label="いま話している話題">
        <h2 class="focused-heading">🎤 いま話している話題</h2>
        <ul class="focused-list">
          {#each topicGroups.focused as topic (topic.id)}
            {@render topicCard(topic, true)}
          {/each}
        </ul>
      </section>
    {/if}

    {#if topicGroups.others.length > 0}
      <ul class="topic-list" style:--projector-cols={projectorColumns}>
        {#each topicGroups.others as topic (topic.id)}
          {@render topicCard(topic, false)}
        {/each}
      </ul>
    {/if}
  {/if}

  {#if !projectorMode}
    <section class="card composer">
      <h2>話題を追加する</h2>
      {#if errorMessage}
        <div class="error-banner" role="alert">{errorMessage}</div>
      {/if}
      <form onsubmit={handleAddTopic}>
        <div class="field">
          <label for="topic-title">話題のタイトル *</label>
          <input
            id="topic-title"
            type="text"
            maxlength="120"
            placeholder="話したい話題を入力..."
            bind:value={newTitle}
            required
          />
        </div>

        <div class="composer-row">
          <div class="field">
            <label for="topic-desc">詳細メモ（任意）</label>
            <textarea
              id="topic-desc"
              rows="2"
              maxlength="1000"
              placeholder="背景や聞きたいことなど"
              bind:value={newDescription}
            ></textarea>
          </div>

          <div class="field author-field">
            <label for="topic-author">ニックネーム（任意）</label>
            <input
              id="topic-author"
              type="text"
              maxlength="40"
              placeholder="匿名"
              bind:value={newAuthorName}
            />
          </div>
        </div>

        <div class="field">
          <label for="topic-image">画像（任意・1枚まで）</label>
          <div
            class="drop-zone"
            class:dragging={isDraggingImage}
            role="region"
            aria-label="画像アップロード領域"
            ondragover={(e) => {
              e.preventDefault();
              isDraggingImage = true;
            }}
            ondragleave={() => (isDraggingImage = false)}
            ondrop={handleDrop}
          >
            <input
              bind:this={fileInputEl}
              id="topic-image"
              type="file"
              accept="image/jpeg,image/png,image/webp,image/gif"
              onchange={handleFileChange}
            />
            <p class="drop-hint">
              {imageProcessing
                ? '画像を圧縮中...'
                : '画像ファイルを選択、またはここにドラッグ＆ドロップ'}
            </p>
          </div>

          {#if newImageDataUrl}
            <div class="preview-box">
              <img src={newImageDataUrl} alt="添付画像のプレビュー" class="preview-img" />
              <button type="button" class="btn btn-secondary btn-sm" onclick={clearSelectedImage}>
                画像を取り消す
              </button>
            </div>
          {/if}
        </div>

        <button type="submit" class="btn btn-primary" disabled={submitting || imageProcessing}>
          {submitting ? '追加中...' : '話題を追加'}
        </button>
      </form>
    </section>
  {/if}
</main>

<QrShareModal
  open={qrOpen}
  url={shareUrl}
  themeTitle={theme.title}
  onClose={() => (qrOpen = false)}
/>

<LinkPreviewModal
  open={linkModal !== null}
  url={linkModal?.url ?? ''}
  title={linkModal?.title ?? ''}
  onClose={() => (linkModal = null)}
/>

<TopicEditModal
  topic={editingTopic}
  onClose={() => (editingTopic = null)}
  onSaved={(updated) => {
    boardGeneration++;
    topics = topics.map((t) => (t.id === updated.id ? updated : t));
  }}
/>

<style>
  .container-wide {
    max-width: 1120px;
  }

  .top-nav {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .nav-actions {
    display: flex;
    gap: 0.5rem;
  }

  .theme-header {
    margin-bottom: 1rem;
  }

  .theme-header h1 {
    margin: 0 0 0.35rem;
    font-size: 1.5rem;
  }

  .theme-desc {
    margin: 0 0 0.5rem;
    color: var(--text-muted);
    white-space: pre-wrap;
  }

  .poll-note {
    margin: 0;
    font-size: 0.8rem;
    color: var(--text-muted);
  }

  .composer {
    margin-top: 1.75rem;
  }

  .composer h2 {
    margin: 0 0 0.75rem;
    font-size: 1.08rem;
  }

  .composer-row {
    display: grid;
    grid-template-columns: 1fr 220px;
    gap: 0.75rem;
  }

  .drop-zone {
    border: 1.5px dashed var(--border);
    border-radius: 10px;
    padding: 0.75rem;
    background: var(--surface-muted);
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
  }

  .drop-zone.dragging {
    border-color: var(--primary);
    background: var(--primary-soft);
  }

  .drop-hint {
    margin: 0;
    font-size: 0.82rem;
    color: var(--text-muted);
  }

  .preview-box {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-top: 0.5rem;
  }

  .preview-img {
    width: 96px;
    height: 72px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid var(--border);
  }

  .topic-thumb-wrap {
    width: 100%;
    border-bottom: 1px solid var(--border);
    background: var(--surface-muted);
  }

  .thumb-link {
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    overflow: hidden;
  }

  .topic-thumb {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.2s ease;
  }

  .thumb-link:hover .topic-thumb {
    transform: scale(1.03);
  }

  .controls {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .filter-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
  }

  .tab-btn {
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text-muted);
    border-radius: 5px;
    padding: 0.35rem 0.85rem;
    font-size: 0.88rem;
    font-weight: 600;
    cursor: pointer;
  }

  .tab-btn.active {
    background: var(--primary);
    border-color: var(--primary);
    color: #ffffff;
  }

  .sort-box {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.9rem;
  }

  .right-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
  }

  .col-switcher {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
  }

  .col-label {
    font-size: 0.9rem;
    margin-right: 0.15rem;
  }

  .col-btn {
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text-muted);
    border-radius: 6px;
    padding: 0.28rem 0.6rem;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
  }

  .col-btn.active {
    background: var(--primary);
    border-color: var(--primary);
    color: #ffffff;
  }

  .sort-box select {
    padding: 0.35rem 0.6rem;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
  }

  .empty-state {
    text-align: center;
    color: var(--text-muted);
    padding: 2rem 1rem;
  }

  .topic-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 1rem;
    align-items: stretch;
  }

  .topic-card {
    display: flex;
    flex-direction: column;
    padding: 0;
    overflow: hidden;
    transition: border-color 0.14s ease;
  }

  .topic-card:hover {
    border-color: var(--border-strong);
  }

  .topic-card.is-discussing {
    border-color: var(--accent);
    box-shadow: inset 3px 0 0 var(--accent);
  }

  .like-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.36rem 0.72rem;
    border: 1px solid var(--border-strong);
    border-radius: 6px;
    background: var(--surface-muted);
    color: var(--text);
    cursor: pointer;
    transition:
      background-color 0.12s ease,
      border-color 0.12s ease,
      transform 0.08s ease;
  }

  .like-btn:hover {
    background: var(--primary-soft);
    border-color: var(--primary);
    color: var(--primary);
  }

  .like-btn:active {
    transform: translateY(1px);
  }

  .like-count {
    font-family: var(--font-mono);
    font-variant-numeric: tabular-nums;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--primary);
  }

  .topic-body {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: 1.05rem 1.1rem;
  }

  .topic-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
    font-size: 0.8rem;
    color: var(--text-muted);
    margin-bottom: 0.45rem;
  }

  .date {
    font-family: var(--font-mono);
    font-variant-numeric: tabular-nums;
    margin-left: auto;
  }

  .status-pill {
    font-weight: 700;
    font-size: 0.74rem;
    padding: 0.15rem 0.5rem;
    border-radius: 4px;
    letter-spacing: 0.02em;
  }

  .status-pending {
    background: var(--primary-soft);
    color: var(--primary);
  }

  .status-discussing {
    background: var(--accent-soft);
    color: #9a3412;
  }

  .status-done {
    background: var(--done-soft);
    color: var(--done);
  }

  .topic-title {
    margin: 0 0 0.45rem;
    font-size: 1.08rem;
    line-height: 1.4;
  }

  .topic-title a {
    color: var(--text);
  }

  .topic-title a:hover {
    color: var(--primary);
  }

  .topic-desc {
    margin: 0 0 0.9rem;
    color: var(--text-muted);
    font-size: 0.9rem;
    white-space: pre-wrap;
    display: -webkit-box;
    line-clamp: 3;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .topic-footer {
    margin-top: auto;
    padding-top: 0.85rem;
    border-top: 1px solid var(--border);
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
  }

  .footer-primary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
  }

  .comment-link {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.86rem;
    font-weight: 600;
  }

  .comment-count {
    font-family: var(--font-mono);
    font-variant-numeric: tabular-nums;
  }

  .topic-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
  }

  .topic-actions select {
    flex: 1;
    padding: 0.32rem 0.55rem;
    border: 1px solid var(--border);
    border-radius: 6px;
    background: var(--surface);
    font-size: 0.84rem;
  }

  .btn-sm {
    padding: 0.32rem 0.65rem;
    font-size: 0.82rem;
  }

  /* プロジェクタモード */
  .projector-mode {
    max-width: none;
    width: 100%;
    padding-inline: clamp(1rem, 2.5vw, 2.5rem);
  }

  .theme-header-projector {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1.5rem;
    border-width: 2px;
    border-color: #44403c;
  }

  .theme-header-main {
    flex: 1;
    min-width: 0;
  }

  .projector-mode .theme-header h1 {
    font-size: 2rem;
    color: #0c0a09;
  }

  .projector-mode .theme-desc {
    font-size: 1.15rem;
    color: #292524;
  }

  .mini-qr-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.25rem;
    padding: 0.5rem;
    border: 2px solid #44403c;
    border-radius: 8px;
    background: #ffffff;
    cursor: zoom-in;
    flex-shrink: 0;
  }

  .mini-qr-btn span {
    font-size: 0.78rem;
    font-weight: 700;
    color: #0c0a09;
  }

  .focused-section {
    margin-bottom: 1.5rem;
  }

  .focused-heading {
    margin: 0 0 0.65rem;
    font-size: 1.2rem;
    color: #92400e;
  }

  .focused-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 1rem;
  }

  .focused-card {
    flex-direction: row;
    border: 3px solid var(--accent);
    box-shadow: 0 6px 20px rgba(217, 119, 6, 0.16);
  }

  .focused-card .topic-thumb-wrap {
    width: 38%;
    max-width: 520px;
    flex-shrink: 0;
    border-bottom: none;
    border-right: 1px solid var(--border);
  }

  .focused-card .thumb-link {
    height: 100%;
    min-height: 220px;
  }

  .focused-card .topic-body {
    padding: 1.4rem 1.6rem;
  }

  .focused-card .topic-title {
    font-size: 1.6rem;
  }

  .focused-card .topic-desc {
    font-size: 1.12rem;
    line-clamp: 5;
    -webkit-line-clamp: 5;
    color: #1e293b;
  }

  .projector-mode .topic-list {
    grid-template-columns: repeat(var(--projector-cols, 3), minmax(0, 1fr));
    gap: 1.5rem;
  }

  .projector-mode .topic-card {
    border-width: 2px;
    border-color: #57534e;
  }

  .projector-mode .topic-title {
    font-size: 1.28rem;
  }

  .projector-mode .topic-desc {
    font-size: 1.02rem;
    color: #292524;
  }

  .projector-mode .like-btn {
    padding: 0.45rem 0.9rem;
    border-width: 2px;
  }

  .projector-mode .like-count {
    font-size: 1.18rem;
  }

  @media (max-width: 1024px) {
    .projector-mode .topic-list {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }

  @media (max-width: 768px) {
    .focused-card {
      flex-direction: column;
    }

    .focused-card .topic-thumb-wrap {
      width: 100%;
      max-width: none;
      border-right: none;
      border-bottom: 1px solid var(--border);
    }

    .theme-header-projector {
      flex-direction: column;
      align-items: flex-start;
    }
  }

  @media (max-width: 640px) {
    .composer-row {
      grid-template-columns: 1fr;
    }

    .topic-list,
    .projector-mode .topic-list {
      grid-template-columns: 1fr;
    }
  }
</style>
