import { fireEvent, render, screen } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import TopicDetailPage from './TopicDetailPage.svelte';
import type { Theme, Topic } from '../types';

const theme: Theme = {
  id: 'theme-1',
  title: '技術トピック',
  description: '',
  createdAt: '2026-12-04T00:00:00Z',
};

const topic: Topic = {
  id: 'topic-1',
  themeId: 'theme-1',
  title: 'リンクカードテスト',
  description: '詳細はこちら https://example.com/article を参照してください。',
  authorName: 'たろう',
  status: 'pending',
  likesCount: 2,
  commentsCount: 0,
  createdAt: '2026-12-04T01:00:00Z',
  imageUrl: null,
  isOwner: false,
};

describe('TopicDetailPage', () => {
  beforeEach(() => {
    localStorage.clear();
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input);
        if (url.startsWith('/api/link-preview')) {
          return new Response(
            JSON.stringify({
              preview: {
                url: 'https://example.com/article',
                title: 'Example Article OGP Title',
                description: 'OGP の説明文です',
                imageUrl: null,
                siteName: 'Example Site',
              },
            }),
            { status: 200 },
          );
        }

        return new Response(JSON.stringify({ theme, topic, comments: [] }), { status: 200 });
      }),
    );
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('linkifies URLs in description and renders OGP link preview card', async () => {
    render(TopicDetailPage, {
      props: { initialTheme: theme, initialTopic: topic, initialComments: [] },
    });

    const inlineLink = screen.getByRole('link', { name: 'https://example.com/article' });
    expect(inlineLink).toHaveAttribute('href', 'https://example.com/article');

    expect(await screen.findByText('Example Article OGP Title')).toBeInTheDocument();
    expect(screen.getByText('OGP の説明文です')).toBeInTheDocument();

    // OGPカードをクリックするとリンク先プレビューモーダルが開く
    await fireEvent.click(screen.getByText('Example Article OGP Title'));
    const dialog = screen.getByRole('dialog', { name: 'Example Article OGP Title' });
    expect(dialog).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '新しいタブで開く' })).toHaveAttribute(
      'href',
      'https://example.com/article',
    );
  });
});
