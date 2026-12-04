import type { RecentThemeEntry } from '../types';

const AUTHOR_TOKEN_KEY = 'dorenisurunn:authorToken';
const NICKNAME_KEY = 'dorenisurunn:nickname';
const RECENT_THEMES_KEY = 'dorenisurunn:recentThemes';
const MAX_RECENT_THEMES = 10;

function generateToken(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

export function getOrCreateAuthorToken(): string {
  try {
    const existing = localStorage.getItem(AUTHOR_TOKEN_KEY);
    if (existing && existing.trim() !== '') {
      return existing;
    }

    const created = generateToken();
    localStorage.setItem(AUTHOR_TOKEN_KEY, created);
    return created;
  } catch {
    return generateToken();
  }
}

export function getNickname(): string {
  try {
    return localStorage.getItem(NICKNAME_KEY) ?? '';
  } catch {
    return '';
  }
}

export function saveNickname(nickname: string): void {
  try {
    localStorage.setItem(NICKNAME_KEY, nickname.trim());
  } catch {
    // ignore storage errors
  }
}

export function getRecentThemes(): RecentThemeEntry[] {
  try {
    const raw = localStorage.getItem(RECENT_THEMES_KEY);
    if (!raw) {
      return [];
    }

    const parsed: unknown = JSON.parse(raw);
    if (!Array.isArray(parsed)) {
      return [];
    }

    return parsed.filter(
      (item): item is RecentThemeEntry =>
        typeof item === 'object' &&
        item !== null &&
        typeof (item as RecentThemeEntry).id === 'string' &&
        typeof (item as RecentThemeEntry).title === 'string' &&
        typeof (item as RecentThemeEntry).visitedAt === 'string',
    );
  } catch {
    return [];
  }
}

export function recordRecentTheme(theme: { id: string; title: string }): void {
  try {
    const current = getRecentThemes().filter((entry) => entry.id !== theme.id);
    const next: RecentThemeEntry[] = [
      {
        id: theme.id,
        title: theme.title,
        visitedAt: new Date().toISOString(),
      },
      ...current,
    ].slice(0, MAX_RECENT_THEMES);

    localStorage.setItem(RECENT_THEMES_KEY, JSON.stringify(next));
  } catch {
    // ignore storage errors
  }
}
