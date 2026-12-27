// The medicine search box. It talks to this app's own search route, never to the API.
// Picking a row fills the hidden input, if there is one, and sends a "pick" event with the row.
const WAIT = 250;
const FEWEST_LETTERS = 3;

for (const box of document.querySelectorAll('[data-search]')) {
  const input = box.querySelector('[role=combobox]');
  const hidden = box.querySelector('input[type=hidden]');
  const list = box.querySelector('[role=listbox]');
  const status = box.querySelector('[role=status]');
  let timer;
  let call;
  let rows = [];
  let active = -1;

  const say = (text, bad = false) => {
    status.textContent = text;
    status.classList.toggle('bad', bad);
  };

  const close = () => {
    list.hidden = true;
    active = -1;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
  };

  const stop = () => {
    clearTimeout(timer);
    call?.abort();
  };

  const move = (to) => {
    list.children[active]?.setAttribute('aria-selected', 'false');
    active = (to + rows.length) % rows.length;
    const option = list.children[active];
    option.setAttribute('aria-selected', 'true');
    option.scrollIntoView({ block: 'nearest' });
    input.setAttribute('aria-activedescendant', option.id);
  };

  const pick = (row) => {
    stop();
    close();
    rows = [];
    input.value = row.product_name;
    if (hidden) hidden.value = row.uuid;
    say(`Picked: ${row.product_name}`);
    box.dispatchEvent(new CustomEvent('pick', { detail: row }));
  };

  // textContent only: nothing from an answer is read as HTML.
  const option = (row, i) => {
    const li = document.createElement('li');
    li.id = `${list.id}-${i}`;
    li.setAttribute('role', 'option');
    li.setAttribute('aria-selected', 'false');
    const name = document.createElement('strong');
    name.textContent = row.product_name;
    const more = document.createElement('span');
    more.textContent = [row.generic_name, row.manufacturer].filter(Boolean).join(', ');
    li.append(name, more);
    li.addEventListener('mousedown', (e) => e.preventDefault()); // the box keeps the focus
    li.addEventListener('click', () => pick(row));
    return li;
  };

  const search = async (q) => {
    call = new AbortController();
    const { signal } = call;
    try {
      const url = new URL(box.dataset.search, location.href);
      url.searchParams.set('q', q);
      const res = await fetch(url, { signal, headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok) {
        say(data.error ?? 'Search is not available right now. Try again in a moment.', true);
        return;
      }
      rows = data.items.slice(0, 10);
      if (!rows.length) {
        say('No medicine found. Check the spelling.');
        return;
      }
      list.replaceChildren(...rows.map(option));
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      say(rows.length === 1 ? '1 medicine found.' : `${rows.length} medicines found.`);
    } catch {
      if (!signal.aborted) say('Search is not available right now. Try again in a moment.', true);
    }
  };

  input.addEventListener('input', () => {
    stop();
    close();
    rows = [];
    if (hidden) hidden.value = '';
    const q = input.value.trim();
    if (q.length < FEWEST_LETTERS) {
      say(`Type at least ${FEWEST_LETTERS} letters.`);
      return;
    }
    say('Searching');
    timer = setTimeout(search, WAIT, q);
  });

  input.addEventListener('keydown', (e) => {
    if (e.isComposing || e.keyCode === 229) return;
    if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && rows.length) {
      e.preventDefault();
      if (list.hidden) {
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
      }
      if (e.key === 'ArrowDown') move(active + 1);
      else move(active < 0 ? rows.length - 1 : active - 1);
    } else if (e.key === 'Enter') {
      e.preventDefault(); // Enter picks a row. It never sends the form from here.
      if (active >= 0) pick(rows[active]);
    } else if (e.key === 'Escape' && !list.hidden) {
      e.preventDefault();
      close();
    }
  });

  input.addEventListener('blur', close);
}
