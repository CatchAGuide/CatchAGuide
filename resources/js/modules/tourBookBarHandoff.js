export const TOUR_BOOK_CARD_SELECTOR = '#booking-tour';
export const TOUR_BOOK_BAR_SELECTOR = '.guidings-book-mobile';
export const TOUR_BOOK_BAR_VISIBLE_CLASS = 'is-visible';

/**
 * Tour page, phones and tablets: show the floating booking bar only while the
 * in-page booking card is scrolled off above the viewport.
 *
 * The observer's root is stretched far below the viewport, so the card counts
 * as "intersecting" until it has left through the top. A plain root would miss
 * jumps (anchors, scroll restoration) that go straight from below to above.
 */
export function initTourBookBarHandoff() {
  const card = document.querySelector(TOUR_BOOK_CARD_SELECTOR);
  const bar = document.querySelector(TOUR_BOOK_BAR_SELECTOR);
  if (!bar) {
    return;
  }

  if (!card || !('IntersectionObserver' in window)) {
    bar.classList.add(TOUR_BOOK_BAR_VISIBLE_CLASS);
    return;
  }

  const observer = new IntersectionObserver(
    (entries) => {
      const { isIntersecting } = entries[entries.length - 1];
      bar.classList.toggle(TOUR_BOOK_BAR_VISIBLE_CLASS, !isIntersecting);
    },
    { rootMargin: '0px 0px 100000px 0px' }
  );

  observer.observe(card);
}
