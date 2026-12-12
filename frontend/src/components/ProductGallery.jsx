import { useEffect, useRef, useState } from 'react';
import Icon from './Icon.jsx';
import { assetUrl } from '../lib/api.js';

// Shopee-style product photos: one large square picture, previous/next
// arrows on it, a "3 / 8" counter, and a row of small thumbnails underneath.
// Click (or tap, or arrow-key) any thumbnail to show that photo; swipe the big
// picture on a phone.
//
// `photos` comes from lib/photos.js. The parent gives this component a `key`
// that changes with the selected size, so each size starts on its first photo.
//
// Only the photo on show is in the page; the others are the small thumbnails
// (160px copies) until clicked, and the next photo is fetched ahead so
// stepping through feels instant.

const THUMB = 64;
const ARROW = { position: 'absolute', top: '50%', transform: 'translateY(-50%)', width: 36, height: 36, borderRadius: '50%', border: 'none', background: 'rgba(255,255,255,0.85)', color: 'var(--color-text)', display: 'flex', alignItems: 'center', justifyContent: 'center', cursor: 'pointer', padding: 0, fontSize: 20, boxShadow: '0 1px 6px rgba(38,32,20,0.25)' };

export default function ProductGallery({ photos, alt }) {
  const [index, setIndex] = useState(0);
  const strip = useRef(null);
  const touchStartX = useRef(null);
  const count = photos.length;
  const current = photos[Math.min(index, count - 1)];

  // Relative, so two quick clicks before a re-render still move two photos.
  function step(delta) {
    setIndex((i) => (i + delta + count) % count);
  }

  // Keep the chosen thumbnail inside the strip's visible area. Scrolls the
  // strip only — scrollIntoView would also move the whole page.
  useEffect(() => {
    const el = strip.current?.children[index];
    if (!el) return;
    const box = strip.current;
    if (el.offsetLeft < box.scrollLeft) box.scrollTo({ left: el.offsetLeft - 4, behavior: 'smooth' });
    else if (el.offsetLeft + el.offsetWidth > box.scrollLeft + box.clientWidth) box.scrollTo({ left: el.offsetLeft + el.offsetWidth - box.clientWidth + 4, behavior: 'smooth' });
  }, [index]);

  // Fetch the photo after this one before it is asked for.
  useEffect(() => {
    if (count < 2) return;
    const next = photos[(index + 1) % count];
    if (next) new Image().src = assetUrl(next.url);
  }, [index, count, photos]);

  if (!current) return null;

  function onKeyDown(event) {
    if (count < 2) return;
    if (event.key === 'ArrowLeft') { event.preventDefault(); step(-1); }
    if (event.key === 'ArrowRight') { event.preventDefault(); step(1); }
  }

  function onTouchEnd(event) {
    const start = touchStartX.current;
    touchStartX.current = null;
    if (start === null || count < 2) return;
    const dx = event.changedTouches[0].clientX - start;
    if (Math.abs(dx) > 40) step(dx < 0 ? 1 : -1);
  }

  return (
    <div role="group" aria-roledescription="carousel" aria-label={`${alt} photos`} onKeyDown={onKeyDown}>
      <div
        onTouchStart={(e) => { touchStartX.current = e.touches[0].clientX; }}
        onTouchEnd={onTouchEnd}
        style={{
          position: 'relative',
          aspectRatio: '1 / 1',
          borderRadius: 'var(--radius-md)',
          overflow: 'hidden',
          background: 'var(--color-tint)',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <img
          key={current.url}
          src={assetUrl(current.url)}
          alt={count > 1 ? `${alt} (photo ${index + 1} of ${count})` : alt}
          style={current.framed ? { maxWidth: '75%', maxHeight: '75%', objectFit: 'contain' } : { width: '100%', height: '100%', objectFit: 'contain' }}
        />
        {count > 1 && (
          <>
            <button type="button" aria-label="Previous photo" onClick={() => step(-1)} style={{ ...ARROW, left: 8 }}>
              <Icon name="chevron-left" />
            </button>
            <button type="button" aria-label="Next photo" onClick={() => step(1)} style={{ ...ARROW, right: 8 }}>
              <Icon name="chevron-right" />
            </button>
            <span
              aria-hidden="true"
              style={{ position: 'absolute', right: 10, bottom: 10, fontSize: 11, fontWeight: 500, color: '#FFFFFF', background: 'rgba(38,32,20,0.6)', borderRadius: 'var(--radius-pill)', padding: '3px 9px', fontVariantNumeric: 'tabular-nums' }}
            >
              {index + 1} / {count}
            </span>
          </>
        )}
      </div>

      {count > 1 && (
        <div ref={strip} style={{ display: 'flex', gap: 8, marginTop: 10, overflowX: 'auto', padding: '2px 2px 6px', scrollbarWidth: 'thin' }}>
          {photos.map((photo, i) => (
            <button
              key={photo.url}
              type="button"
              aria-label={`Show photo ${i + 1} of ${count}`}
              aria-current={i === index ? 'true' : undefined}
              onClick={() => setIndex(i)}
              onMouseEnter={() => { new Image().src = assetUrl(photo.url); }}
              style={{
                flex: `0 0 ${THUMB}px`,
                width: THUMB,
                height: THUMB,
                padding: 0,
                cursor: 'pointer',
                background: 'var(--color-tint)',
                borderRadius: 'var(--radius-sm)',
                overflow: 'hidden',
                border: i === index ? '2px solid var(--color-accent)' : '1px solid var(--color-border)',
                opacity: i === index ? 1 : 0.8,
              }}
            >
              <img
                src={assetUrl(photo.thumb)}
                alt=""
                loading="lazy"
                decoding="async"
                width={THUMB}
                height={THUMB}
                style={{ width: '100%', height: '100%', objectFit: photo.framed ? 'contain' : 'cover', padding: photo.framed ? 6 : 0, boxSizing: 'border-box', display: 'block' }}
              />
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
