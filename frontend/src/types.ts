export type TopicStatus = 'pending' | 'discussing' | 'done';

export interface Theme {
  id: string;
  title: string;
  description: string;
  createdAt: string;
}

export interface Topic {
  id: string;
  themeId: string;
  title: string;
  description: string;
  authorName: string;
  status: TopicStatus;
  likesCount: number;
  commentsCount: number;
  createdAt: string;
  imageUrl: string | null;
  isOwner: boolean;
}

export interface Comment {
  id: string;
  themeId: string;
  topicId: string;
  body: string;
  authorName: string;
  createdAt: string;
  isOwner: boolean;
}

export interface RecentThemeEntry {
  id: string;
  title: string;
  visitedAt: string;
}

export interface LinkPreview {
  url: string;
  title: string;
  description: string;
  imageUrl: string | null;
  siteName: string;
}

export type InitialPageData =
  | { page: 'home' }
  | { page: 'theme'; theme: Theme; topics: Topic[] }
  | { page: 'topic'; theme: Theme; topic: Topic; comments: Comment[] }
  | { page: 'not_found'; message: string };
