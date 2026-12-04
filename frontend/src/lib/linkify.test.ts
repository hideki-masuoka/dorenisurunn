import { describe, expect, it } from 'vitest';
import { extractUniqueUrls, parseTextWithLinks } from './linkify';

describe('linkify helpers', () => {
  it('splits plain text and URLs without trailing punctuation', () => {
    const segments = parseTextWithLinks('参考記事: https://example.com/path?a=1。ぜひ見てね！');
    expect(segments).toEqual([
      { type: 'text', value: '参考記事: ' },
      { type: 'link', value: 'https://example.com/path?a=1' },
      { type: 'text', value: '。ぜひ見てね！' },
    ]);
  });

  it('extracts unique URLs up to maxCount', () => {
    const text = `
      https://a.example.com
      https://b.example.com
      https://a.example.com
      https://c.example.com
      https://d.example.com
    `;
    expect(extractUniqueUrls(text, 3)).toEqual([
      'https://a.example.com',
      'https://b.example.com',
      'https://c.example.com',
    ]);
  });
});
