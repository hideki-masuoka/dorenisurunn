import { beforeEach, describe, expect, it } from 'vitest';
import {
  getNickname,
  getOrCreateAuthorToken,
  getRecentThemes,
  recordRecentTheme,
  saveNickname,
} from './storage';

describe('storage helpers', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  it('persists and reuses author token', () => {
    const first = getOrCreateAuthorToken();
    const second = getOrCreateAuthorToken();
    expect(first.length).toBeGreaterThan(8);
    expect(second).toBe(first);
  });

  it('records recent themes without duplicates and keeps latest first', () => {
    recordRecentTheme({ id: 't1', title: 'テーマ1' });
    recordRecentTheme({ id: 't2', title: 'テーマ2' });
    recordRecentTheme({ id: 't1', title: 'テーマ1更新' });

    const list = getRecentThemes();
    expect(list).toHaveLength(2);
    expect(list[0]?.id).toBe('t1');
    expect(list[0]?.title).toBe('テーマ1更新');
    expect(list[1]?.id).toBe('t2');
  });

  it('saves and reads nickname', () => {
    expect(getNickname()).toBe('');
    saveNickname('たろう');
    expect(getNickname()).toBe('たろう');
  });
});
