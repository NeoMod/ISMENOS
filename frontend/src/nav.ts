import { ref } from 'vue';

export type Tab = 'today' | 'history' | 'stats' | 'settings';

const TABS: Tab[] = ['today', 'history', 'stats', 'settings'];

/** The page lives in the URL hash so the phone's back button moves inside the app instead of closing it. */
function parseHash(hash: string): { tab: Tab; page: string } {
  const [tab, ...page] = hash.replace(/^#\/?/, '').split('/');
  return { tab: TABS.find((item) => item === tab) ?? 'today', page: page.join('/') };
}

export const route = ref(parseHash(window.location.hash));

export function goTo(tab: Tab, page = '') {
  window.location.hash = page ? `/${tab}/${page}` : `/${tab}`;
  syncRoute();
}

function syncRoute() {
  const next = parseHash(window.location.hash);
  if (next.tab === route.value.tab && next.page === route.value.page) {
    return;
  }

  route.value = next;
  window.scrollTo(0, 0);
}

window.addEventListener('hashchange', syncRoute);
