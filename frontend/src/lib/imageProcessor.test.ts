import { describe, expect, it } from 'vitest';
import { calculateFitSize, compressImageFile } from './imageProcessor';

describe('imageProcessor', () => {
  it('keeps dimensions when smaller than maxDimension', () => {
    expect(calculateFitSize(640, 480, 960)).toEqual({ width: 640, height: 480 });
  });

  it('scales landscape and portrait images proportionally', () => {
    expect(calculateFitSize(1920, 1080, 960)).toEqual({ width: 960, height: 540 });
    expect(calculateFitSize(1080, 1920, 960)).toEqual({ width: 540, height: 960 });
  });

  it('rejects unsupported mime types such as svg', async () => {
    const svgFile = new File(['<svg></svg>'], 'evil.svg', { type: 'image/svg+xml' });
    await expect(compressImageFile(svgFile)).rejects.toThrow(/JPEG \/ PNG \/ WebP \/ GIF/);
  });
});
