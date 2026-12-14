import type { ReactNode } from 'react';

/** Text with one (case-insensitive) word / phrase in the accent colour — twin of scribble_text() in PHP (Design v3.1). */
export function scribbleText(text: string, word?: string | null, tone: 'orange' | 'light' | 'ink' = 'orange'): ReactNode {
  if (!word) return text;
  const i = text.toLowerCase().indexOf(word.toLowerCase());
  if (i < 0) return text;
  return (
    <>
      {text.slice(0, i)}
      <span className={tone === 'light' ? 'hl hl-light' : 'hl'}>{text.slice(i, i + word.length)}</span>
      {text.slice(i + word.length)}
    </>
  );
}
