const ALLOWED_MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);
const MAX_DIMENSION = 960;
const MAX_RAW_BYTES = 358400; // 350 KB

export function calculateFitSize(
  width: number,
  height: number,
  maxDimension: number = MAX_DIMENSION,
): { width: number; height: number } {
  if (width <= 0 || height <= 0) {
    return { width: 1, height: 1 };
  }

  if (width <= maxDimension && height <= maxDimension) {
    return { width, height };
  }

  if (width >= height) {
    return {
      width: maxDimension,
      height: Math.max(1, Math.round((height * maxDimension) / width)),
    };
  }

  return {
    width: Math.max(1, Math.round((width * maxDimension) / height)),
    height: maxDimension,
  };
}

function estimateBase64Bytes(dataUrl: string): number {
  const commaIdx = dataUrl.indexOf(',');
  if (commaIdx === -1) {
    return 0;
  }
  const b64 = dataUrl.slice(commaIdx + 1);
  return Math.floor((b64.length * 3) / 4);
}

function readFileAsDataUrl(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => {
      if (typeof reader.result === 'string') {
        resolve(reader.result);
      } else {
        reject(new Error('画像の読み込みに失敗しました。'));
      }
    };
    reader.onerror = () => reject(new Error('画像の読み込みに失敗しました。'));
    reader.readAsDataURL(file);
  });
}

function loadImageElement(src: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error('画像のデコードに失敗しました。'));
    img.src = src;
  });
}

export async function compressImageFile(file: File): Promise<string> {
  if (!ALLOWED_MIME_TYPES.has(file.type)) {
    throw new Error('JPEG / PNG / WebP / GIF 形式の画像を選択してください。');
  }

  const rawDataUrl = await readFileAsDataUrl(file);
  if (file.type === 'image/gif') {
    if (estimateBase64Bytes(rawDataUrl) > MAX_RAW_BYTES) {
      throw new Error('GIF画像は350KB以内のファイルを選択してください。');
    }
    return rawDataUrl;
  }

  const img = await loadImageElement(rawDataUrl);
  const target = calculateFitSize(img.naturalWidth || img.width, img.naturalHeight || img.height);

  const canvas = document.createElement('canvas');
  canvas.width = target.width;
  canvas.height = target.height;
  const ctx = canvas.getContext('2d');
  if (!ctx) {
    throw new Error('画像の変換処理に失敗しました。');
  }

  ctx.drawImage(img, 0, 0, target.width, target.height);

  const outputMime = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
  let result = canvas.toDataURL(outputMime, 0.82);

  if (estimateBase64Bytes(result) > MAX_RAW_BYTES) {
    result = canvas.toDataURL('image/jpeg', 0.72);
  }
  if (estimateBase64Bytes(result) > MAX_RAW_BYTES) {
    result = canvas.toDataURL('image/jpeg', 0.55);
  }
  if (estimateBase64Bytes(result) > MAX_RAW_BYTES) {
    throw new Error('画像サイズが大きすぎます。別の画像を選択してください。');
  }

  return result;
}
