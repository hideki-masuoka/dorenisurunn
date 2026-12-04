import type { InitialPageData } from '../types';

export function readInitialData(doc: Document = document): InitialPageData {
  const element = doc.getElementById('initial-data');
  if (!element || !element.textContent) {
    throw new Error('Initial data element #initial-data not found.');
  }

  return JSON.parse(element.textContent) as InitialPageData;
}
