export interface TextSegment {
  type: 'text' | 'link';
  value: string;
}

const URL_REGEX = /https?:\/\/[A-Za-z0-9\-._~:/?#[\]@!$&'()*+,;=%]+/g;
const TRAILING_PUNCTUATION = /[.,!?;:)\]}]+$/;

export function parseTextWithLinks(text: string): TextSegment[] {
  if (!text) {
    return [];
  }

  const segments: TextSegment[] = [];
  let lastIndex = 0;

  for (const match of text.matchAll(URL_REGEX)) {
    const raw = match[0];
    const start = match.index ?? 0;

    if (start > lastIndex) {
      segments.push({ type: 'text', value: text.slice(lastIndex, start) });
    }

    const cleaned = raw.replace(TRAILING_PUNCTUATION, '');
    const trailing = raw.slice(cleaned.length);

    if (cleaned.length > 'https://'.length) {
      segments.push({ type: 'link', value: cleaned });
      if (trailing) {
        segments.push({ type: 'text', value: trailing });
      }
    } else {
      segments.push({ type: 'text', value: raw });
    }

    lastIndex = start + raw.length;
  }

  if (lastIndex < text.length) {
    segments.push({ type: 'text', value: text.slice(lastIndex) });
  }

  return segments;
}

export function extractUniqueUrls(text: string, maxCount: number = 3): string[] {
  const seen = new Set<string>();
  const result: string[] = [];

  for (const segment of parseTextWithLinks(text)) {
    if (segment.type === 'link' && !seen.has(segment.value)) {
      seen.add(segment.value);
      result.push(segment.value);
      if (result.length >= maxCount) {
        break;
      }
    }
  }

  return result;
}
