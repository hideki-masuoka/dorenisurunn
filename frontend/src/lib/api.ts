import type { Comment, LinkPreview, Theme, Topic, TopicStatus } from '../types';
import { getOrCreateAuthorToken } from './storage';

async function requestJson<T>(url: string, init: RequestInit = {}): Promise<T> {
  const token = getOrCreateAuthorToken();
  const headers = new Headers(init.headers);
  headers.set('X-Author-Token', token);
  if (init.body !== undefined && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  const response = await fetch(url, { ...init, headers });
  const data = (await response.json()) as T & { error?: string };
  if (!response.ok) {
    throw new Error(data.error ?? `Request failed with status ${response.status}`);
  }

  return data;
}

export async function createTheme(title: string, description: string): Promise<Theme> {
  const res = await requestJson<{ theme: Theme }>('/api/themes', {
    method: 'POST',
    body: JSON.stringify({ title, description }),
  });
  return res.theme;
}

export async function fetchThemeBoard(themeId: string): Promise<{ theme: Theme; topics: Topic[] }> {
  return requestJson<{ theme: Theme; topics: Topic[] }>(
    `/api/themes/${encodeURIComponent(themeId)}`,
  );
}

export async function createTopic(
  themeId: string,
  payload: { title: string; description: string; authorName: string; imageDataUrl?: string | null },
): Promise<Topic> {
  const res = await requestJson<{ topic: Topic }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics`,
    {
      method: 'POST',
      body: JSON.stringify(payload),
    },
  );
  return res.topic;
}

export async function likeTopic(themeId: string, topicId: string): Promise<Topic> {
  const res = await requestJson<{ topic: Topic }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}/likes`,
    { method: 'POST' },
  );
  return res.topic;
}

export async function updateTopicStatus(
  themeId: string,
  topicId: string,
  status: TopicStatus,
): Promise<Topic> {
  const res = await requestJson<{ topic: Topic }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}/status`,
    {
      method: 'PATCH',
      body: JSON.stringify({ status }),
    },
  );
  return res.topic;
}

export type ImageEditAction = 'keep' | 'replace' | 'remove';

export async function updateTopic(
  themeId: string,
  topicId: string,
  payload: {
    title: string;
    description: string;
    imageAction: ImageEditAction;
    imageDataUrl?: string | null;
  },
): Promise<Topic> {
  const res = await requestJson<{ topic: Topic }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}`,
    {
      method: 'PATCH',
      body: JSON.stringify(payload),
    },
  );
  return res.topic;
}

export async function deleteTopic(themeId: string, topicId: string): Promise<void> {
  await requestJson<{ ok: boolean }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}`,
    { method: 'DELETE' },
  );
}

export async function fetchTopicDetail(
  themeId: string,
  topicId: string,
): Promise<{ theme: Theme; topic: Topic; comments: Comment[] }> {
  return requestJson<{ theme: Theme; topic: Topic; comments: Comment[] }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}`,
  );
}

export async function createComment(
  themeId: string,
  topicId: string,
  payload: { body: string; authorName: string },
): Promise<Comment> {
  const res = await requestJson<{ comment: Comment }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}/comments`,
    {
      method: 'POST',
      body: JSON.stringify(payload),
    },
  );
  return res.comment;
}

export async function deleteComment(
  themeId: string,
  topicId: string,
  commentId: string,
): Promise<void> {
  await requestJson<{ ok: boolean }>(
    `/api/themes/${encodeURIComponent(themeId)}/topics/${encodeURIComponent(topicId)}/comments/${encodeURIComponent(commentId)}`,
    { method: 'DELETE' },
  );
}

export async function fetchLinkPreview(url: string): Promise<LinkPreview> {
  const res = await requestJson<{ preview: LinkPreview }>(
    `/api/link-preview?url=${encodeURIComponent(url)}`,
  );
  return res.preview;
}
