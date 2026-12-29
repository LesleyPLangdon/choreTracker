// "Install" for Android: puts a First Mate icon on the home screen that opens full screen.
import { h, mount } from './ui.js';

let offer = null; // Chrome's saved install prompt, when it has one
const boxes = new Set();

window.addEventListener('beforeinstallprompt', (event) => {
  event.preventDefault();
  offer = event;
  boxes.forEach(paint);
});
window.addEventListener('appinstalled', () => {
  offer = null;
  boxes.forEach((box) => mount(box));
});

const installed = () => window.matchMedia('(display-mode: standalone)').matches;
const onAndroid = () => /Android/i.test(navigator.userAgent);

/** A kid's icon and a parent's icon start in different places, so each has its own manifest file. */
export function useManifest(forKid) {
  let link = document.querySelector('link[rel=manifest]');
  if (!link) {
    link = document.head.appendChild(document.createElement('link'));
    link.rel = 'manifest';
  }
  const file = forKid ? 'manifest-kid.json' : 'manifest.json';
  if (link.getAttribute('href') !== file) link.setAttribute('href', file);
}

function paint(box) {
  if (installed()) return mount(box);
  if (offer) {
    return mount(box, h('button', {
      class: 'secondary small',
      onclick: async () => {
        const prompt = offer;
        offer = null; // Chrome allows each offer to be used once
        prompt.prompt();
        await prompt.userChoice;
        boxes.forEach(paint);
      },
    }, '📲 Install First Mate'));
  }
  return mount(box, onAndroid() ? h('p', { class: 'hint' }, 'To add an icon: tap the browser menu (⋮), then "Install app" or "Add to Home screen".') : null);
}

/** A spot on a screen for the Install button. It stays empty where there's nothing to offer. */
export function installBox() {
  const box = h('div', { class: 'center', style: 'margin-top:14px' });
  boxes.forEach((old) => { if (!old.isConnected) boxes.delete(old); });
  boxes.add(box);
  paint(box);
  return box;
}
