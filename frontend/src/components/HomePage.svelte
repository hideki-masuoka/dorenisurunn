<script lang="ts">
  import { createTheme } from '../lib/api';
  import { getRecentThemes, recordRecentTheme } from '../lib/storage';
  import { formatDateTime } from '../lib/topicHelpers';

  let title = $state('');
  let description = $state('');
  let submitting = $state(false);
  let errorMessage = $state('');
  let recentThemes = $state(getRecentThemes());

  async function handleSubmit(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    errorMessage = '';

    if (title.trim() === '') {
      errorMessage = 'テーマタイトルを入力してください。';
      return;
    }

    submitting = true;
    try {
      const theme = await createTheme(title, description);
      recordRecentTheme({ id: theme.id, title: theme.title });
      recentThemes = getRecentThemes();
      window.location.href = `/themes/${encodeURIComponent(theme.id)}`;
    } catch (error) {
      errorMessage = error instanceof Error ? error.message : 'テーマの作成に失敗しました。';
    } finally {
      submitting = false;
    }
  }
</script>

<main class="container">
  <header class="hero">
    <p class="eyebrow">DORENISURUNN // TOPIC BOARD</p>
    <h1>どれにするんな？</h1>
    <p class="lead">
      複数の話題を持ち寄って、イイネやコメントでピックアップしながら皆で話すための話題ボード
    </p>
  </header>

  <section class="card form-card">
    <h2>新しいテーマを作成する</h2>
    <p class="hint">
      作成したテーマのURL・QRコードを参加者に共有してすぐ始められます（ログイン不要）。
    </p>

    {#if errorMessage}
      <div class="error-banner" role="alert">{errorMessage}</div>
    {/if}

    <form onsubmit={handleSubmit}>
      <div class="field">
        <label for="theme-title">テーマタイトル *</label>
        <input
          id="theme-title"
          type="text"
          maxlength="100"
          placeholder="例: PHPカンファレンス懇親会 話題ボード"
          bind:value={title}
          required
        />
      </div>

      <div class="field">
        <label for="theme-description">説明・ルール（任意）</label>
        <textarea
          id="theme-description"
          rows="3"
          maxlength="500"
          placeholder="例: 話したい話題を自由に追加してください！イイネが多いものから話しましょう。"
          bind:value={description}
        ></textarea>
      </div>

      <button type="submit" class="btn btn-primary" disabled={submitting}>
        {submitting ? '作成中...' : 'テーマを作成する'}
      </button>
    </form>
  </section>

  {#if recentThemes.length > 0}
    <section class="card recent-card">
      <h2>最近アクセスしたテーマ</h2>
      <ul class="recent-list">
        {#each recentThemes as item (item.id)}
          <li>
            <a href={`/themes/${encodeURIComponent(item.id)}`} class="recent-link">
              <span class="recent-title">{item.title}</span>
              <span class="recent-date">{formatDateTime(item.visitedAt)}</span>
            </a>
          </li>
        {/each}
      </ul>
    </section>
  {/if}
</main>

<style>
  .hero {
    padding: 1rem 0 1.4rem;
    margin-bottom: 1.5rem;
    border-bottom: 2px solid var(--text);
  }

  .eyebrow {
    margin: 0 0 0.35rem;
    font-family: var(--font-mono);
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    color: var(--accent);
  }

  .hero h1 {
    margin: 0 0 0.45rem;
    font-size: 2.15rem;
    line-height: 1.2;
  }

  .lead {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.98rem;
  }

  .form-card {
    margin-bottom: 1.25rem;
  }

  .form-card h2,
  .recent-card h2 {
    margin: 0 0 0.4rem;
    font-size: 1.15rem;
  }

  .hint {
    margin: 0 0 1rem;
    color: var(--text-muted);
    font-size: 0.9rem;
  }

  .recent-list {
    list-style: none;
    margin: 0.75rem 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .recent-link {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    padding: 0.65rem 0.85rem;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface-muted);
    color: var(--text);
  }

  .recent-link:hover {
    border-color: var(--primary);
    text-decoration: none;
  }

  .recent-title {
    font-weight: 600;
  }

  .recent-date {
    font-family: var(--font-mono);
    font-variant-numeric: tabular-nums;
    font-size: 0.8rem;
    color: var(--text-muted);
    white-space: nowrap;
  }
</style>
