import { describe, expect, it } from 'vitest';
import { filterAndSortTopics } from './topicHelpers';
import type { Topic } from '../types';

const sampleTopics: Topic[] = [
  {
    id: '1',
    themeId: 't1',
    title: 'A',
    description: '',
    authorName: '',
    status: 'pending',
    likesCount: 2,
    commentsCount: 0,
    createdAt: '2026-12-04T01:00:00Z',
    imageUrl: null,
    isOwner: false,
  },
  {
    id: '2',
    themeId: 't1',
    title: 'B',
    description: '',
    authorName: '',
    status: 'discussing',
    likesCount: 5,
    commentsCount: 1,
    createdAt: '2026-12-04T02:00:00Z',
    imageUrl: null,
    isOwner: true,
  },
  {
    id: '3',
    themeId: 't1',
    title: 'C',
    description: '',
    authorName: '',
    status: 'done',
    likesCount: 1,
    commentsCount: 0,
    createdAt: '2026-12-04T03:00:00Z',
    imageUrl: null,
    isOwner: false,
  },
];

describe('filterAndSortTopics', () => {
  it('sorts by likes descending', () => {
    const res = filterAndSortTopics(sampleTopics, 'all', 'likes');
    expect(res.map((t) => t.id)).toEqual(['2', '1', '3']);
  });

  it('sorts by newest descending', () => {
    const res = filterAndSortTopics(sampleTopics, 'all', 'newest');
    expect(res.map((t) => t.id)).toEqual(['3', '2', '1']);
  });

  it('filters by status', () => {
    const res = filterAndSortTopics(sampleTopics, 'discussing', 'likes');
    expect(res.map((t) => t.id)).toEqual(['2']);
  });
});
