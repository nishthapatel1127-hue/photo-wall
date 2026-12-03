'use strict';

const duration = Number(document.body.dataset.seconds) * 1000;
const slide = document.getElementById('slide');
const caption = document.getElementById('caption');
const idle = document.getElementById('idle');

const fresh = [];   // just uploaded: always played first
const replays = []; // earlier photos of returning visitors
let cursor = -1;
let current = 0;
let timer = null;

function showIdle() {
  current = 0;
  slide.hidden = true;
  caption.hidden = true;
  idle.hidden = false;
}

function next() {
  clearTimeout(timer);
  timer = null;
  const item = fresh.shift() || replays.shift();
  if (!item) {
    showIdle();
    return;
  }
  current = item.photo;
  const loader = new Image();
  timer = setTimeout(next, duration + 10000); // safety net for a stalled load
  loader.onload = () => {
    if (current !== item.photo) return;
    clearTimeout(timer);
    slide.src = loader.src;
    caption.textContent = item.name;
    slide.hidden = false;
    caption.hidden = false;
    idle.hidden = true;
    timer = setTimeout(next, duration); // full duration starts once visible
  };
  loader.onerror = next; // deleted or unreachable: skip
  loader.src = 'photo.php?id=' + item.photo;
}

async function poll() {
  const asked = current;
  try {
    const response = await fetch(`feed.php?after=${cursor}&current=${asked}`, { cache: 'no-store' });
    if (response.status === 403) {
      location.reload();
      return;
    }
    if (response.ok) {
      const data = await response.json();
      cursor = data.cursor;
      for (const item of data.events) {
        (item.isNew ? fresh : replays).push(item);
      }
      // Ignore the answer if the slide changed while the request was in flight.
      if (!data.currentExists && asked === current) next();
      else if (timer === null) next();
    }
  } catch (error) {
    console.warn('Feed unavailable, retrying', error);
  }
  setTimeout(poll, 2000);
}

poll();
