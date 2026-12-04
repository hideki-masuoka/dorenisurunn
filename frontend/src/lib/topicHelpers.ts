import type { Topic, TopicStatus } from '../types';

export const STATUS_LABELS: Record<TopicStatus, string> = {
  pending: '未議論',
  discussing: '話し中',
  done: '完了',
};

export type StatusFilter = 'all' | TopicStatus;
export type SortOrder = 'likes' | 'newest';

export function filterAndSortTopics(
  topics: Topic[],
  filter: StatusFilter,
  sort: SortOrder,
): Topic[] {
  const filtered = filter === 'all' ? [...topics] : topics.filter((t) => t.status === filter);

  filtered.sort((a, b) => {
    if (sort === 'likes' && b.likesCount !== a.likesCount) {
      return b.likesCount - a.likesCount;
    }

    return b.createdAt.localeCompare(a.createdAt);
  });

  return filtered;
}

export function formatDateTime(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return iso;
  }

  return new Intl.DateTimeFormat('ja-JP', {
    month: 'numeric',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}
