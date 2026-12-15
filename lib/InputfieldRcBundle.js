/**
 * Bundle editor in the ProcessWire page editor.
 * The field value is one JSON textarea. This UI never posts the other inputs.
 */
document.addEventListener("alpine:init", () => {
  Alpine.data("rcBundleEditor", () => ({
    pageId: 0,
    seq: 0,
    items: [],
    images: [],
    searchUrl: "",
    productUrl: "",
    timers: {},
    tokens: {},

    init() {
      const raw = JSON.parse(this.$el.querySelector(".rc-bundle-state").textContent);
      this.pageId = raw.pageId || 0;
      this.seq = raw.seq || 0;
      this.images = raw.images || [];
      this.searchUrl = raw.searchUrl;
      this.productUrl = raw.productUrl;
      this.items = (raw.items || []).map((item) => ({
        ...item,
        options: this.asOptions(item.options),
        labels: this.asOptions(item.labels),
        query: "",
        results: [],
        note: "",
      }));
      this.$watch("items", () => this.sync());
      this.sync();
      const form = this.$el.closest("form");
      if (form) form.addEventListener("submit", () => this.sync());
    },

    asOptions(options) {
      if (!options || Array.isArray(options)) return {};
      return options;
    },

    stableOptions(options) {
      const out = {};
      if (!options || Array.isArray(options)) return out;
      const varIDs = Object.keys(options).map(Number).filter((n) => n > 0).sort((a, b) => a - b);
      for (const varID of varIDs) {
        const bucket = options[varID];
        if (!bucket || Array.isArray(bucket)) continue;
        const optIDs = Object.keys(bucket).map(Number).filter((n) => n > 0).sort((a, b) => a - b);
        if (!optIDs.length) continue;
        out[String(varID)] = {};
        for (const optID of optIDs) {
          const row = bucket[optID] || {};
          out[String(varID)][String(optID)] = {
            price: String(row.price ?? ""),
            label: String(row.label ?? ""),
            image: Math.max(0, parseInt(row.image, 10) || 0),
          };
        }
      }
      return out;
    },

    sync() {
      const rows = [];
      for (const item of this.items) {
        if (!item.product) continue;
        const options = this.stableOptions(item.options);
        const row = {
          product: item.product,
          amount: Math.max(1, parseInt(item.amount, 10) || 1),
          options,
        };
        const labels = this.stableLabels(item.labels, options);
        if (Object.keys(labels).length) row.labels = labels;
        rows.push(row);
      }
      this.$refs.value.value = rows.length ? JSON.stringify(rows) : "";
    },

    // shop headings of choice groups that are part of the bundle (same order as PHP)
    stableLabels(labels, options) {
      const out = {};
      if (!labels || Array.isArray(labels)) return out;
      const varIDs = Object.keys(labels).map(Number).filter((n) => n > 0).sort((a, b) => a - b);
      for (const varID of varIDs) {
        const text = String(labels[varID] ?? "").trim();
        if (text && options[String(varID)]) out[String(varID)] = text;
      }
      return out;
    },

    choiceCount(item, variation) {
      return variation.options.filter((opt) => this.isOn(item, variation.id, opt.id)).length;
    },

    add() {
      this.items.push({
        uid: ++this.seq,
        product: 0,
        amount: 1,
        options: {},
        labels: {},
        detail: null,
        missing: false,
        query: "",
        results: [],
        note: "",
      });
    },

    remove(idx) {
      this.items.splice(idx, 1);
    },

    change(item) {
      item.product = 0;
      item.detail = null;
      item.missing = false;
      item.options = {};
      item.labels = {};
      item.query = "";
      item.results = [];
      item.note = "";
    },

    queueSearch(item) {
      clearTimeout(this.timers[item.uid]);
      this.timers[item.uid] = setTimeout(() => this.runSearch(item), 200);
    },

    async runSearch(item) {
      const q = item.query.trim();
      if (q.length < 2) {
        item.results = [];
        return;
      }
      const url = new URL(this.searchUrl, window.location.origin);
      url.searchParams.set("q", q);
      url.searchParams.set("exclude", String(this.pageId));
      const token = (this.tokens[item.uid] || 0) + 1;
      this.tokens[item.uid] = token;
      try {
        const res = await fetch(url, { headers: { Accept: "application/json" } });
        if (this.tokens[item.uid] !== token) return;
        const data = res.ok ? await res.json() : [];
        item.results = Array.isArray(data) ? data : [];
      } catch (e) {
        if (this.tokens[item.uid] === token) item.results = [];
      }
    },

    async pick(item, hit) {
      item.results = [];
      item.query = "";
      item.note = "";
      try {
        const url = new URL(this.productUrl, window.location.origin);
        url.searchParams.set("id", hit.id);
        const res = await fetch(url, { headers: { Accept: "application/json" } });
        const data = await res.json();
        if (!res.ok || data.error) throw new Error(data.error || "Produkt nicht geladen");
        item.product = data.id;
        item.detail = data;
        item.missing = false;
        item.options = {};
        item.labels = {};
      } catch (e) {
        item.note = e.message || "Produkt nicht geladen";
      }
    },

    isOn(item, varId, optId) {
      const bucket = item.options && item.options[varId];
      return !!(bucket && bucket[optId]);
    },

    onToggle(item, varId, optId, checked) {
      if (!item.options || Array.isArray(item.options)) item.options = {};
      if (!item.options[varId]) item.options[varId] = {};
      if (checked) {
        if (!item.options[varId][optId]) {
          item.options[varId][optId] = { price: "", label: "", image: 0 };
        }
      } else {
        delete item.options[varId][optId];
        if (!Object.keys(item.options[varId]).length) delete item.options[varId];
      }
    },

    setImage(item, varId, optId, n) {
      const row = item.options[varId] && item.options[varId][optId];
      if (!row) return;
      row.image = Number(row.image) === n ? 0 : n;
    },

    status(item, variation) {
      const n = this.choiceCount(item, variation);
      if (n === 0) {
        return variation.required
          ? { label: "Pflicht", tone: "warn", hint: "Mindestens eine Option erlauben" }
          : { label: "Nicht enthalten", tone: "mute", hint: "Ohne erlaubte Option ist diese Variation nicht im Bundle" };
      }
      if (n === 1) return { label: "Fix", tone: "ok", hint: "Diese Option ist fest enthalten" };
      return { label: "Auswahl", tone: "ok", hint: "Der Kunde wählt eine Option" };
    },

    problems(item) {
      const out = [];
      if (!item.product) return out;
      if (item.missing || !item.detail) {
        out.push("Das Produkt gibt es nicht mehr.");
        return out;
      }
      if (item.detail.bundle) out.push("Dieses Produkt ist selbst ein Bundle.");
      if (item.product === this.pageId) out.push("Ein Bundle kann sich nicht selbst enthalten.");
      if (this.items.filter((row) => row.product === item.product).length > 1) {
        out.push("Doppelt enthalten. Bitte die Stückzahl verwenden.");
      }
      if (item.detail.sold) out.push("Dieses Produkt ist ausverkauft.");
      for (const variation of item.detail.variations || []) {
        const bucket = (item.options && item.options[variation.id]) || {};
        const live = new Set(variation.options.map((opt) => opt.id));
        const ids = Object.keys(bucket).map(Number).filter((id) => id > 0);
        const still = ids.filter((id) => live.has(id));
        if (variation.required && still.length === 0) {
          out.push("Für „" + variation.title + "“ ist keine Option erlaubt.");
        } else if (ids.length > 0 && still.length === 0) {
          out.push("Die erlaubten Optionen für „" + variation.title + "“ gibt es nicht mehr.");
        }
      }
      return out;
    },

    isBroken() {
      return this.items.some((item) => this.problems(item).length > 0);
    },

    dragFrom: null,

    dragStart(idx, event) {
      this.dragFrom = idx;
      event.dataTransfer.effectAllowed = "move";
      event.dataTransfer.setData("text/plain", String(idx));
    },

    dragOver(event) {
      event.preventDefault();
    },

    drop(idx, event) {
      event.preventDefault();
      const from = this.dragFrom;
      this.dragFrom = null;
      if (from === null || from === idx) return;
      const next = this.items.slice();
      const [row] = next.splice(from, 1);
      next.splice(idx, 0, row);
      this.items = next;
    },
  }));
});
