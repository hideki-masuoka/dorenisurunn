<script lang="ts">
  import HomePage from './components/HomePage.svelte';
  import ThemePage from './components/ThemePage.svelte';
  import TopicDetailPage from './components/TopicDetailPage.svelte';
  import type { InitialPageData } from './types';

  interface Props {
    data: InitialPageData;
  }

  let { data }: Props = $props();
</script>

{#if data.page === 'home'}
  <HomePage />
{:else if data.page === 'theme'}
  <ThemePage initialTheme={data.theme} initialTopics={data.topics} />
{:else if data.page === 'topic'}
  <TopicDetailPage
    initialTheme={data.theme}
    initialTopic={data.topic}
    initialComments={data.comments}
  />
{:else}
  <main class="container">
    <section class="card not-found">
      <h1>404 Not Found</h1>
      <p>{data.message}</p>
      <a href="/" class="btn btn-primary">トップページへ戻る</a>
    </section>
  </main>
{/if}

<style>
  .not-found {
    text-align: center;
    padding: 2.5rem 1rem;
    margin-top: 2rem;
  }

  .not-found h1 {
    margin: 0 0 0.5rem;
  }

  .not-found p {
    margin: 0 0 1.25rem;
    color: var(--text-muted);
  }
</style>
