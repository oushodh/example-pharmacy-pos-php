// The counter page. It uses this app's own routes: /items, /items/{sku} and /sales.
const $ = (id) => document.getElementById(id);
const money = (amount) => `Tk ${amount.toFixed(2)}`;
const sale = new Map(); // sku: { item, qty }
let items = [];
let picked = null;

// textContent only: nothing from an answer is read as HTML.
const el = (tag, props = {}, ...children) => {
  const node = Object.assign(document.createElement(tag), props);
  node.append(...children);
  return node;
};

const ask = async (path, body) => {
  const options = body && { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) };
  let data;
  let ok;
  try {
    const res = await fetch(path, options);
    ok = res.ok;
    data = await res.json();
  } catch {
    throw new Error('The till did not get an answer. Try again.');
  }
  if (!ok) throw new Error(data.error);
  return data;
};

const addButton = (item) =>
  el('button', {
    className: 'button quiet',
    type: 'button',
    textContent: item.stock > 0 ? 'Add' : 'Out of stock',
    disabled: item.stock < 1,
    ariaLabel: item.stock > 0 ? `Add ${item.name}` : `${item.name} is out of stock`,
    onclick: () => addToSale(item),
  });

const itemRow = (item) =>
  el('li', {}, el('div', {}, el('strong', { textContent: item.name }), el('small', { textContent: `${money(item.price)}, ${item.stock} in stock, SKU ${item.sku}` })), addButton(item));

const loadItems = async () => {
  try {
    ({ items } = await ask('/items'));
    $('items').replaceChildren(...items.map(itemRow));
  } catch (e) {
    $('items').replaceChildren(el('li', { textContent: e.message }));
  }
};

const addToSale = (item) => {
  const line = sale.get(item.sku) ?? { item, qty: 0 };
  line.item = item;
  line.qty = Math.min(line.qty + 1, item.stock);
  sale.set(item.sku, line);
  $('sale-status').textContent = `${item.name}: ${line.qty} in this sale.`;
  drawSale();
};

const drawTotal = () => {
  const total = [...sale.values()].reduce((sum, { item, qty }) => sum + item.price * qty, 0);
  $('total').textContent = money(total);
};

const drawSale = () => {
  $('lines').replaceChildren(...[...sale.values()].map((line) => {
    const { item } = line;
    const qty = el('input', { type: 'number', min: 1, max: item.stock, step: 1, value: line.qty, inputMode: 'numeric', ariaLabel: `Quantity of ${item.name}` });
    qty.addEventListener('change', () => {
      line.qty = Math.min(Math.max(Math.trunc(Number(qty.value)) || 1, 1), item.stock);
      qty.value = line.qty;
      drawTotal();
    });
    const remove = el('button', { className: 'button quiet', type: 'button', textContent: 'Remove', ariaLabel: `Remove ${item.name}` });
    remove.addEventListener('click', () => {
      sale.delete(item.sku);
      drawSale();
    });
    return el('li', {}, el('div', {}, el('strong', { textContent: item.name }), el('small', { textContent: `${money(item.price)} each` })), qty, remove);
  }));
  $('empty').hidden = sale.size > 0;
  $('save').disabled = sale.size === 0;
  drawTotal();
};

const facts = (rows) => el('dl', {}, ...rows.map(([name, ...value]) => el('div', {}, el('dt', { textContent: name }), el('dd', {}, ...value))));

const showItem = (item) => {
  const parts = [el('ul', { className: 'rows' }, itemRow(item))];
  if (item.live) {
    parts.push(el('h2', { textContent: item.live.product_name }));
    if (item.live.picture) parts.push(el('img', { className: 'picture', src: `/images/${item.live.picture}`, alt: item.live.product_name, width: 160, height: 160 }));
    parts.push(facts(Object.entries(item.live.facts)));
    if (item.live.mrp.length) {
      parts.push(el('h3', { textContent: 'MRP' }), facts(item.live.mrp.map((p) => [p.label, `${money(p.amount)} `, el('small', { textContent: `Source: ${p.source}` })])));
    }
  } else if (item.live === false) {
    parts.push(el('p', { textContent: 'Medicine details are not available right now.' }));
  }
  $('found').replaceChildren(...parts);
};

const open = async (sku) => {
  const mine = picked;
  $('found').replaceChildren(el('p', { textContent: 'Reading the details' }));
  try {
    const item = await ask(`/items/${encodeURIComponent(sku)}`);
    if (mine === picked) showItem(item);
  } catch (e) {
    if (mine === picked) $('found').replaceChildren(el('p', { className: 'bad', textContent: e.message }));
  }
};

$('search').addEventListener('pick', ({ detail }) => {
  picked = detail;
  $('new-item').hidden = detail.stocked;
  $('new-item').reset();
  $('new-item-status').textContent = '';
  $('found').replaceChildren();
  if (detail.stocked) open(detail.sku);
});

$('new-item').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = new FormData(e.target);
  try {
    const item = await ask('/items', {
      sku: form.get('sku'), name: form.get('name'), price: Number(form.get('price')), stock: Number(form.get('stock')), oushodh_uuid: picked.uuid,
    });
    $('new-item').hidden = true;
    loadItems();
    open(item.sku);
  } catch (error) {
    $('new-item-status').textContent = error.message;
  }
});

$('save').addEventListener('click', async () => {
  $('save').disabled = true;
  try {
    const saved = await ask('/sales', { lines: [...sale].map(([sku, { qty }]) => ({ sku, qty })) });
    sale.clear();
    $('found').replaceChildren(); // its stock number is old now
    $('sale-status').textContent = `Sale ${saved.id} is saved. Total ${money(saved.total)}.`;
  } catch (e) {
    $('sale-status').textContent = `The sale is not saved: ${e.message}`;
  }
  drawSale();
  loadItems();
});

loadItems();
