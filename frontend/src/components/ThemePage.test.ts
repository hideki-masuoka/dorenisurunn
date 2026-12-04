import { fireEvent, render, screen, within } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ThemePage from './ThemePage.svelte';
import type { Theme, Topic } from '../types';

const theme: Theme = {
  id: 'theme-1',
  title: 'PHP座談会',
  description: 'なんでも話そう',
  createdAt: '2026-12-04T00:00:00Z',
};

const topics: Topic[] = [
  {
    id: 'top-1',
    themeId: 'theme-1',
    title: '自分の話題',
    description: '',
    authorName: 'たろう',
    status: 'pending',
    likesCount: 1,
    commentsCount: 0,
    createdAt: '2026-12-04T01:00:00Z',
    imageUrl: null,
    isOwner: true,
  },
  {
    id: 'top-2',
    themeId: 'theme-1',
    title: '他人の話し中話題',
    description: '',
    authorName: 'はなこ',
    status: 'discussing',
    likesCount: 4,
    commentsCount: 2,
    createdAt: '2026-12-04T02:00:00Z',
    imageUrl: '/api/themes/theme-1/topics/top-2/image',
    isOwner: false,
  },
];

describe('ThemePage', () => {
  beforeEach(() => {
    localStorage.clear();
    let currentLikes = 4;
    let currentTitle = topics[0].title;
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        if (url.endsWith('/likes')) {
          currentLikes += 1;
          return new Response(
            JSON.stringify({
              topic: { ...topics[1], likesCount: currentLikes },
            }),
            { status: 200 },
          );
        }
        if (init?.method === 'PATCH' && url.endsWith('/topics/top-1')) {
          const payload = JSON.parse(String(init.body)) as { title: string; description: string };
          currentTitle = payload.title;
          return new Response(
            JSON.stringify({
              topic: { ...topics[0], title: currentTitle, description: payload.description },
            }),
            { status: 200 },
          );
        }
        return new Response(
          JSON.stringify({
            theme,
            topics: [
              { ...topics[0], title: currentTitle },
              { ...topics[1], likesCount: currentLikes },
            ],
          }),
          { status: 200 },
        );
      }),
    );
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('renders topics, filters by status, allows repeated likes, and shows delete only for owner', async () => {
    render(ThemePage, { props: { initialTheme: theme, initialTopics: topics } });

    expect(screen.getByText('PHP座談会')).toBeInTheDocument();
    expect(screen.getByText('自分の話題')).toBeInTheDocument();
    expect(screen.getByText('他人の話し中話題')).toBeInTheDocument();

    // 所有者の話題のみ削除・編集ボタンが1つずつ表示される
    expect(screen.getAllByRole('button', { name: '削除' })).toHaveLength(1);
    expect(screen.getAllByRole('button', { name: '編集' })).toHaveLength(1);

    // 編集モーダルでタイトルを更新
    await fireEvent.click(screen.getByRole('button', { name: '編集' }));
    const editDialog = screen.getByRole('dialog', { name: '話題を編集する' });
    const editTitleInput = within(editDialog).getByLabelText('話題のタイトル *');
    await fireEvent.input(editTitleInput, { target: { value: '編集後の話題タイトル' } });
    await fireEvent.click(within(editDialog).getByRole('button', { name: '変更を保存' }));
    expect(await screen.findByText('編集後の話題タイトル')).toBeInTheDocument();

    // 「話し中」タブで絞り込み
    await fireEvent.click(screen.getByRole('tab', { name: '話し中' }));
    expect(screen.queryByText('自分の話題')).not.toBeInTheDocument();
    expect(screen.getByText('他人の話し中話題')).toBeInTheDocument();

    // イイネボタンをクリック
    const likeBtn = screen.getByRole('button', { name: /他人の話し中話題 にイイネする/ });
    await fireEvent.click(likeBtn);
    expect(likeBtn).toHaveTextContent('5');

    // QRシェアモーダルが開く
    await fireEvent.click(screen.getByRole('button', { name: 'QRコードでシェア' }));
    expect(screen.getByRole('dialog')).toBeInTheDocument();
    await fireEvent.click(screen.getByRole('button', { name: '閉じる' }));

    // 画像サムネイルをクリックすると拡大モーダルが開く
    const thumbBtn = screen.getByRole('button', { name: '他人の話し中話題 の画像を拡大表示' });
    await fireEvent.click(thumbBtn);
    expect(screen.getByRole('dialog', { name: /拡大表示/ })).toBeInTheDocument();
  });

  it('toggles projector mode with focused discussing section and hides composer', async () => {
    render(ThemePage, { props: { initialTheme: theme, initialTopics: topics } });

    expect(screen.getByText('話題を追加する')).toBeInTheDocument();

    const projectorBtn = screen.getByRole('button', { name: /プロジェクタ表示/ });
    await fireEvent.click(projectorBtn);

    expect(screen.getByRole('region', { name: 'いま話している話題' })).toBeInTheDocument();
    expect(screen.queryByText('話題を追加する')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '削除' })).not.toBeInTheDocument();
    expect(window.location.search).toContain('projector=1');

    // 列数を3, 4, 5で切り替え可能
    const col4Btn = screen.getByRole('button', { name: '4列' });
    await fireEvent.click(col4Btn);
    expect(col4Btn).toHaveAttribute('aria-pressed', 'true');
    const topicList = screen.getByText('自分の話題').closest('ul');
    expect(topicList).toHaveStyle('--projector-cols: 4');

    await fireEvent.click(screen.getByRole('button', { name: /通常表示に戻す/ }));
    expect(screen.getByText('話題を追加する')).toBeInTheDocument();
    expect(window.location.search).not.toContain('projector=1');
  });
});
