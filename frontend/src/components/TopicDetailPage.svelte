<script lang="ts">
  import { onMount, untrack } from 'svelte';
  import {
    createComment,
    deleteComment,
    deleteTopic,
    fetchTopicDetail,
    likeTopic,
    updateTopicStatus,
  } from '../lib/api';
  import { getNickname, saveNickname } from '../lib/storage';
  import {
    buildThemeLink,
    readInitialProjectorMode,
    syncProjectorQueryParam,
  } from '../lib/projector';
  import { extractUniqueUrls } from '../lib/linkify';
  import { STATUS_LABELS, formatDateTime } from '../lib/topicHelpers';
  import type { Comment, Theme, Topic, TopicStatus } from '../types';
  import Icon from './Icon.svelte';
  import ImageLightboxModal from './ImageLightboxModal.svelte';
  import LinkifiedText from './LinkifiedText.svelte';
  import LinkPreviewList from './LinkPreviewList.svelte';
  import LinkPreviewModal from './LinkPreviewModal.svelte';
  import TopicEditModal from './TopicEditModal.svelte';

  interface Props {
    initialTheme: Theme;
    initialTopic: Topic;
    initialComments: Comment[];
  }

  let { initialTheme, initialTopic, initialComments }: Props = $props();

  let theme = $state<Theme>(untrack(() => initialTheme));
  let topic = $state<Topic>(untrack(() => initialTopic));
  let comments = $state<Comment[]>(untrack(() => initialComments));
  let refreshing = $state(false);
  let projectorMode = $state(readInitialProjectorMode());

  function toggleProjectorMode(): void {
    projectorMode = !projectorMode;
    syncProjectorQueryParam(projectorMode);
  }

  let commentBody = $state('');
  let authorName = $state(getNickname());
  let submitting = $state(false);
  let errorMessage = $state('');
  let lightboxOpen = $state(false);
  let linkModal = $state<{ url: string; title: string } | null>(null);
  let editingOpen = $state(false);
  let detailGeneration = 0;

  async function refreshDetail(): Promise<void> {
    const gen = ++detailGeneration;
    refreshing = true;
    try {
      const data = await fetchTopicDetail(theme.id, topic.id);
      if (gen !== detailGeneration) {
        return;
      }
      theme = data.theme;
      topic = data.topic;
      comments = data.comments;
    } catch {
      // 次回ポーリングで再試行
    } finally {
      if (gen === detailGeneration) {
        refreshing = false;
      }
    }
  }

  onMount(() => {
    void refreshDetail();
    const timer = window.setInterval(() => {
      void refreshDetail();
    }, 8000);

    return () => {
      window.clearInterval(timer);
    };
  });

  async function handleLike(): Promise<void> {
    detailGeneration++;
    topic = { ...topic, likesCount: topic.likesCount + 1 };
    try {
      topic = await likeTopic(theme.id, topic.id);
    } catch {
      void refreshDetail();
    }
  }

  async function handleStatusChange(nextStatus: TopicStatus): Promise<void> {
    detailGeneration++;
    try {
      topic = await updateTopicStatus(theme.id, topic.id, nextStatus);
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : 'ステータス更新に失敗しました。';
    }
  }

  async function handleDeleteTopic(): Promise<void> {
    try {
      await deleteTopic(theme.id, topic.id);
      window.location.href = `/themes/${encodeURIComponent(theme.id)}`;
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : '話題の削除に失敗しました。';
    }
  }

  async function handleAddComment(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    errorMessage = '';

    if (commentBody.trim() === '') {
      errorMessage = 'コメント本文を入力してください。';
      return;
    }

    submitting = true;
    detailGeneration++;
    try {
      saveNickname(authorName);
      const created = await createComment(theme.id, topic.id, {
        body: commentBody,
        authorName,
      });
      comments = [...comments, created];
      topic = { ...topic, commentsCount: topic.commentsCount + 1 };
      commentBody = '';
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : 'コメントの投稿に失敗しました。';
    } finally {
      submitting = false;
    }
  }

  async function handleDeleteComment(commentId: string): Promise<void> {
    detailGeneration++;
    try {
      await deleteComment(theme.id, topic.id, commentId);
      comments = comments.filter((c) => c.id !== commentId);
      topic = { ...topic, commentsCount: Math.max(0, topic.commentsCount - 1) };
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : 'コメントの削除に失敗しました。';
    }
  }
</script>

<main class="container" class:projector-mode={projectorMode}>
  <nav class="top-nav">
    <a href={buildThemeLink(theme.id, projectorMode)}>← {theme.title} の一覧へ戻る</a>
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
      <button type="button" class="btn btn-secondary" onclick={refreshDetail} disabled={refreshing}>
        <Icon name="refresh" size={15} />
        <span>{refreshing ? '更新中...' : '最新に更新'}</span>
      </button>
    </div>
  </nav>

  {#if errorMessage}
    <div class="error-banner" role="alert">{errorMessage}</div>
  {/if}

  <div class="detail-layout">
    <article class="card detail-card">
      <div class="detail-meta">
        <span class={`status-pill status-${topic.status}`}>{STATUS_LABELS[topic.status]}</span>
        <span>投稿者: {topic.authorName || '匿名'}</span>
        <span>{formatDateTime(topic.createdAt)}</span>
      </div>

      <h1>{topic.title}</h1>

      {#if topic.description}
        <p class="detail-desc">
          <LinkifiedText
            text={topic.description}
            onOpenUrl={(url) => (linkModal = { url, title: url })}
          />
        </p>
        <LinkPreviewList
          urls={extractUniqueUrls(topic.description)}
          onOpenUrl={(url, title) => (linkModal = { url, title: title ?? url })}
        />
      {/if}

      {#if topic.imageUrl}
        <div class="detail-image-wrap">
          <button
            type="button"
            class="detail-image-btn"
            onclick={() => (lightboxOpen = true)}
            aria-label="画像を拡大表示"
          >
            <img src={topic.imageUrl} alt={`${topic.title} の添付画像`} class="detail-image" />
          </button>
        </div>
      {/if}

      <div class="detail-actions">
        <button type="button" class="btn btn-primary" onclick={handleLike}>
          <Icon name="thumb" size={16} />
          <span>イイネ ({topic.likesCount})</span>
        </button>

        <select
          aria-label="ステータスを変更"
          value={topic.status}
          onchange={(e) =>
            handleStatusChange((e.currentTarget as HTMLSelectElement).value as TopicStatus)}
        >
          <option value="pending">未議論</option>
          <option value="discussing">話し中</option>
          <option value="done">完了</option>
        </select>

        {#if topic.isOwner && !projectorMode}
          <button type="button" class="btn btn-secondary" onclick={() => (editingOpen = true)}>
            <Icon name="edit" size={15} />
            <span>編集</span>
          </button>
          <button type="button" class="btn btn-danger" onclick={handleDeleteTopic}>
            <Icon name="trash" size={15} />
            <span>この話題を削除</span>
          </button>
        {/if}
      </div>
    </article>

    <section class="card comments-section">
      <h2>コメント ({comments.length})</h2>

      {#if comments.length === 0}
        <p class="empty-comments">まだコメントはありません。感想や質問を書いてみましょう！</p>
      {:else}
        <ul class="comment-list">
          {#each comments as comment (comment.id)}
            <li class="comment-item">
              <div class="comment-head">
                <strong>{comment.authorName || '匿名'}</strong>
                <span class="comment-date">{formatDateTime(comment.createdAt)}</span>
                {#if comment.isOwner && !projectorMode}
                  <button
                    type="button"
                    class="btn btn-danger btn-xs"
                    onclick={() => handleDeleteComment(comment.id)}
                  >
                    <Icon name="trash" size={13} />
                    <span>削除</span>
                  </button>
                {/if}
              </div>
              <p class="comment-body">{comment.body}</p>
            </li>
          {/each}
        </ul>
      {/if}

      {#if !projectorMode}
        <form class="comment-form" onsubmit={handleAddComment}>
          <h3>コメントを投稿する</h3>
          <div class="field">
            <label for="comment-body">コメント *</label>
            <textarea
              id="comment-body"
              rows="3"
              maxlength="1000"
              placeholder="コメントを入力..."
              bind:value={commentBody}
              required
            ></textarea>
          </div>

          <div class="field author-field">
            <label for="comment-author">ニックネーム（任意）</label>
            <input
              id="comment-author"
              type="text"
              maxlength="40"
              placeholder="匿名"
              bind:value={authorName}
            />
          </div>

          <button type="submit" class="btn btn-primary" disabled={submitting}>
            {submitting ? '投稿中...' : 'コメントを投稿'}
          </button>
        </form>
      {/if}
    </section>
  </div>
</main>

{#if topic.imageUrl}
  <ImageLightboxModal
    open={lightboxOpen}
    src={topic.imageUrl}
    alt={`${topic.title} の添付画像`}
    onClose={() => (lightboxOpen = false)}
  />
{/if}

<LinkPreviewModal
  open={linkModal !== null}
  url={linkModal?.url ?? ''}
  title={linkModal?.title ?? ''}
  onClose={() => (linkModal = null)}
/>

<TopicEditModal
  topic={editingOpen ? topic : null}
  onClose={() => (editingOpen = false)}
  onSaved={(updated) => {
    detailGeneration++;
    topic = updated;
  }}
/>

<style>
  .top-nav {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .detail-card {
    margin-bottom: 1.25rem;
  }

  .detail-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.6rem;
    font-size: 0.85rem;
    color: var(--text-muted);
    margin-bottom: 0.5rem;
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

  .detail-card h1 {
    margin: 0 0 0.65rem;
    font-size: 1.5rem;
  }

  .detail-desc {
    margin: 0 0 1rem;
    white-space: pre-wrap;
    color: var(--text);
  }

  .detail-image-wrap {
    margin-bottom: 1rem;
  }

  .detail-image-btn {
    padding: 0;
    border: 1px solid var(--border);
    border-radius: 12px;
    overflow: hidden;
    background: var(--surface-muted);
    cursor: zoom-in;
    display: inline-block;
    max-width: 100%;
  }

  .detail-image {
    display: block;
    max-width: 100%;
    max-height: 460px;
    width: auto;
    height: auto;
    object-fit: contain;
  }

  .detail-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.65rem;
  }

  .detail-actions select {
    padding: 0.52rem 0.75rem;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
  }

  .comments-section h2 {
    margin: 0 0 0.75rem;
    font-size: 1.15rem;
  }

  .empty-comments {
    color: var(--text-muted);
    margin: 0 0 1.25rem;
  }

  .comment-list {
    list-style: none;
    margin: 0 0 1.5rem;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .comment-item {
    padding: 0.8rem 0.9rem;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface-muted);
  }

  .comment-head {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    font-size: 0.85rem;
    margin-bottom: 0.35rem;
  }

  .comment-date {
    font-family: var(--font-mono);
    font-variant-numeric: tabular-nums;
    color: var(--text-muted);
  }

  .btn-xs {
    margin-left: auto;
    padding: 0.2rem 0.5rem;
    font-size: 0.78rem;
  }

  .comment-body {
    margin: 0;
    white-space: pre-wrap;
  }

  .comment-form h3 {
    margin: 0 0 0.75rem;
    font-size: 1rem;
  }

  .author-field {
    max-width: 260px;
  }

  .nav-actions {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
  }

  .projector-mode {
    max-width: none;
    width: 100%;
    padding-inline: clamp(1rem, 3vw, 3rem);
  }

  @media (min-width: 1024px) {
    .projector-mode .detail-layout {
      display: grid;
      grid-template-columns: minmax(0, 1.35fr) minmax(320px, 1fr);
      gap: 1.5rem;
      align-items: start;
    }

    .projector-mode .detail-card {
      margin-bottom: 0;
    }
  }

  .projector-mode .detail-card,
  .projector-mode .comments-section {
    border-width: 2px;
    border-color: #57534e;
  }

  .projector-mode .detail-card h1 {
    font-size: 2rem;
    color: #0c0a09;
  }

  .projector-mode .detail-desc {
    font-size: 1.2rem;
    color: #292524;
  }

  .projector-mode .comment-body {
    font-size: 1.12rem;
    color: #0c0a09;
  }
</style>
