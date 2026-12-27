<h1>Till</h1>
<noscript><p class="notice">The till needs JavaScript.</p></noscript>
<div class="till">
    <div>
        <section class="card pad">
            <div class="combo" id="search" data-search="/search">
                <label for="medicine">Find a medicine</label>
                <input id="medicine" type="text" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="medicine-list" aria-describedby="medicine-status" autocomplete="off" spellcheck="false" maxlength="100">
                <ul id="medicine-list" role="listbox" aria-label="Medicines" hidden></ul>
                <p class="hint" id="medicine-status" role="status">Type at least 3 letters of a brand, a generic name or a manufacturer.</p>
            </div>
            <div id="found" aria-live="polite"></div>
            <form id="new-item" hidden>
                <p>You do not stock this medicine yet. Add it to your items:</p>
                <div class="pair">
                    <div class="field"><label for="name">Your name for it</label><input id="name" name="name" maxlength="150" required></div>
                    <div class="field"><label for="sku">SKU</label><input id="sku" name="sku" maxlength="50" pattern="[A-Za-z0-9_\-]+" title="Letters, numbers, - and _" required></div>
                    <div class="field"><label for="price">Your price (Tk)</label><input id="price" name="price" type="number" min="0" max="9999999" step="0.01" inputmode="decimal" required></div>
                    <div class="field"><label for="stock">Stock</label><input id="stock" name="stock" type="number" min="0" max="9999999" step="1" inputmode="numeric" required></div>
                </div>
                <button class="button" type="submit">Add to my items</button>
                <p class="hint bad" id="new-item-status" role="status"></p>
            </form>
        </section>
        <section class="card pad">
            <h2>Your items</h2>
            <ul class="rows" id="items"></ul>
        </section>
    </div>
    <section class="card pad" aria-labelledby="sale-title">
        <h2 id="sale-title">This sale</h2>
        <p id="empty">Nothing here yet. Add an item.</p>
        <ul class="rows" id="lines"></ul>
        <p class="total">Total <strong id="total">Tk 0.00</strong></p>
        <button class="button" id="save" type="button" disabled>Save the sale</button>
        <p class="hint" id="sale-status" role="status"></p>
    </section>
</div>
