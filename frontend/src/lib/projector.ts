import QRCode from 'qrcode';
import type { Topic } from '../types';

export function isProjectorModeFromSearch(search: string): boolean {
  const params = new URLSearchParams(search);
  return params.get('projector') === '1';
}

export function readInitialProjectorMode(): boolean {
  if (typeof window === 'undefined') {
    return false;
  }
  return isProjectorModeFromSearch(window.location.search);
}

export function syncProjectorQueryParam(enabled: boolean): void {
  if (typeof window === 'undefined') {
    return;
  }

  const url = new URL(window.location.href);
  if (enabled) {
    url.searchParams.set('projector', '1');
  } else {
    url.searchParams.delete('projector');
  }
  window.history.replaceState({}, '', url.toString());
}

export function buildShareUrl(href: string): string {
  try {
    const url = new URL(href);
    url.searchParams.delete('projector');
    return url.toString();
  } catch {
    return href;
  }
}

export function buildThemeLink(themeId: string, projectorMode: boolean): string {
  const base = `/themes/${encodeURIComponent(themeId)}`;
  return projectorMode ? `${base}?projector=1` : base;
}

export function buildTopicLink(themeId: string, topicId: string, projectorMode: boolean): string {
  const base = `/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}`;
  return projectorMode ? `${base}?projector=1` : base;
}

export function splitFocusedTopics(topics: Topic[]): { focused: Topic[]; others: Topic[] } {
  const focused: Topic[] = [];
  const others: Topic[] = [];

  for (const topic of topics) {
    if (topic.status === 'discussing') {
      focused.push(topic);
    } else {
      others.push(topic);
    }
  }

  return { focused, others };
}

export async function generateQrDataUrl(url: string, width: number = 220): Promise<string> {
  const svg = await QRCode.toString(url, { type: 'svg', margin: 2, width });
  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
}
