import { describe, expect, it } from 'vitest';
import {
  buildShareUrl,
  buildThemeLink,
  buildTopicLink,
  isProjectorModeFromSearch,
  splitFocusedTopics,
} from './projector';
import type { Topic } from '../types';

const makeTopic = (id: string, status: Topic['status']): Topic => ({
  id,
  themeId: 't1',
  title: `Topic ${id}`,
  description: '',
  authorName: '',
  status,
  likesCount: 1,
  commentsCount: 0,
  createdAt: '2026-12-04T00:00:00Z',
  imageUrl: null,
  isOwner: false,
});

describe('projector helpers', () => {
  it('detects projector=1 query parameter', () => {
    expect(isProjectorModeFromSearch('?projector=1')).toBe(true);
    expect(isProjectorModeFromSearch('?foo=bar&projector=1')).toBe(true);
    expect(isProjectorModeFromSearch('')).toBe(false);
    expect(isProjectorModeFromSearch('?projector=0')).toBe(false);
  });

  it('strips projector parameter from share URL', () => {
    expect(buildShareUrl('https://example.com/themes/t1?projector=1')).toBe(
      'https://example.com/themes/t1',
    );
    expect(buildShareUrl('https://example.com/themes/t1?foo=1&projector=1')).toBe(
      'https://example.com/themes/t1?foo=1',
    );
  });

  it('preserves projector parameter in navigation links when enabled', () => {
    expect(buildThemeLink('t1', false)).toBe('/themes/t1');
    expect(buildThemeLink('t1', true)).toBe('/themes/t1?projector=1');
    expect(buildTopicLink('t1', 'top1', false)).toBe('/themes/t1/topics/top1');
    expect(buildTopicLink('t1', 'top1', true)).toBe('/themes/t1/topics/top1?projector=1');
  });

  it('splits discussing topics into focused list', () => {
    const t1 = makeTopic('1', 'pending');
    const t2 = makeTopic('2', 'discussing');
    const t3 = makeTopic('3', 'done');

    const { focused, others } = splitFocusedTopics([t1, t2, t3]);
    expect(focused.map((t) => t.id)).toEqual(['2']);
    expect(others.map((t) => t.id)).toEqual(['1', '3']);
  });
});
