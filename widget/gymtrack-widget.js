(() => {
  "use strict";

  const script = document.currentScript;
  if (!script) return;

  const apiUrl = script.dataset.apiUrl;
  const apiKey = script.dataset.apiKey;
  const targetSelector = script.dataset.target || "";
  // Pricing endpoint: set data-pricing-url, or it is derived from data-api-url (/api/items -> /api/pricing).
  const pricingUrl = script.dataset.pricingUrl ||
  (apiUrl || "")
    .replace(/\/backend\/api_items\.php$/, "/backend/api_pricing.php")
    .replace(/\/items\/?$/, "/pricing");

  if (!apiUrl || !apiKey) {
    console.error("[GymTrack Widget] Add data-api-url and data-api-key to the script tag.");
    return;
  }

  if (!customElements.get("gymtrack-widget")) {
    class GymTrackWidget extends HTMLElement {
      constructor() {
        super();
        this.attachShadow({ mode: "open" });
        this.page = 1;
        this.query = "";
        this.sort = "name_asc";
        this.loading = false;
        this.pricingLoaded = false;
        this.pricingLoading = false;
        this.tab = "exercises";

        this.shadowRoot.innerHTML = `
          <style>
            :host {
              display:block;
              color:#f4f4f5;
              font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
              line-height:1.5;
              --accent:#c7f36b;
              --muted:#a1a1aa;
            }
            * { box-sizing:border-box; }
            .shell {
              max-width:1100px; margin:0 auto; padding:clamp(16px,3vw,26px);
              border:1px solid #2c2f35; border-radius:18px; background:#101113;
            }
            .eyebrow { margin:0 0 5px; color:var(--accent); font-size:11px; font-weight:800; letter-spacing:.15em; }
            h2 { margin:0; color:#fff; font-size:clamp(23px,4vw,31px); letter-spacing:-.04em; }
            .subtitle { margin:5px 0 0; color:var(--muted); font-size:13px; }
            .toolbar { display:flex; flex-wrap:wrap; gap:9px; margin:19px 0; }
            input,select,button { font:inherit; }
            input,select {
              min-height:42px; padding:9px 12px; border:1px solid #3b3e45;
              border-radius:9px; background:#1b1d22; color:#f4f4f5;
            }
            input { flex:1 1 220px; min-width:0; }
            button {
              min-height:42px; padding:9px 15px; border:0; border-radius:9px;
              background:var(--accent); color:#15180f; font-weight:800; cursor:pointer;
            }
            button:disabled { opacity:.45; cursor:not-allowed; }
            .status { padding:16px 2px; color:var(--muted); font-size:14px; }
            .error { color:#fca5a5; }
            .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,225px),1fr)); gap:14px; }
            .card { overflow:hidden; min-width:0; border:1px solid #30333a; border-radius:13px; background:#191b20; }
            .card img { display:block; width:100%; height:155px; object-fit:cover; background:#292c32; }
            .content { padding:14px; }
            .tag { display:inline-block; margin-bottom:9px; padding:4px 8px; border:1px solid #4a5237; border-radius:99px; color:var(--accent); font-size:10px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
            h3 { margin:0 0 7px; color:#fff; font-size:17px; }
            .description { min-height:21px; margin:0 0 13px; color:#b8bbc3; font-size:13px; }
            .bottom { display:flex; align-items:center; justify-content:space-between; gap:8px; }
            .id { color:var(--muted); font-size:11px; }
            .bottom a { color:var(--accent); font-size:12px; font-weight:800; text-decoration:none; }
            .bottom a:hover { text-decoration:underline; }
            .footer { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:18px; color:var(--muted); font-size:12px; }
            .pager { display:flex; gap:8px; }
            .tabs { display:flex; gap:6px; margin:18px 0 0; border-bottom:1px solid #2c2f35; }
            .tab {
              min-height:40px; padding:8px 16px; border-radius:9px 9px 0 0;
              background:transparent; color:var(--muted); font-weight:700;
              border-bottom:2px solid transparent;
            }
            .tab:hover { color:#fff; }
            .tab[aria-selected="true"] { color:var(--accent); border-bottom-color:var(--accent); }
            .tab[hidden], [hidden] { display:none !important; }
            .panel { padding-top:2px; }
            .pricing-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,225px),1fr)); gap:14px; margin-top:19px; }
            .plan { position:relative; min-width:0; padding:20px 16px; border:1px solid #30333a; border-radius:13px; background:#191b20; }
            .plan.best { border-color:var(--accent); box-shadow:0 0 0 1px var(--accent) inset; }
            .badge { position:absolute; top:-10px; right:14px; padding:3px 10px; border-radius:99px; background:var(--accent); color:#15180f; font-size:10px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
            .plan h3 { margin:0 0 10px; font-size:18px; }
            .price { margin:0; color:#fff; font-size:30px; font-weight:800; letter-spacing:-.03em; }
            .duration { margin:2px 0 14px; color:var(--muted); font-size:13px; }
            .plan ul { margin:0; padding:0; list-style:none; color:#b8bbc3; font-size:13px; }
            .plan li { padding:6px 0; border-top:1px solid #272a30; }
            .plan li strong { color:#fff; }
            .save { color:var(--accent); font-weight:800; }
            @media(max-width:520px) {
              .tabs { overflow-x:auto; }
              .shell { border-radius:12px; }
              .toolbar > * { width:100%; }
              .footer { align-items:flex-start; flex-direction:column; }
            }
          </style>
          <section class="shell" aria-label="GymTrack exercise library">
            <p class="eyebrow">GYMTRACK • EXERCISE CATALOG</p>
            <h2>Explore Exercises</h2>
            <p class="subtitle">Exercise records and membership pricing provided by the GymTrack API</p>
            <div class="tabs" role="tablist" aria-label="GymTrack sections">
              <button class="tab tab-exercises" type="button" role="tab" id="tab-exercises" aria-selected="true" aria-controls="panel-exercises">Exercises</button>
              <button class="tab tab-pricing" type="button" role="tab" id="tab-pricing" aria-selected="false" aria-controls="panel-pricing" hidden>Pricing</button>
            </div>
            <div class="panel panel-exercises" role="tabpanel" id="panel-exercises" aria-labelledby="tab-exercises">
            <div class="toolbar">
              <input class="search" type="search" placeholder="Search exercise or muscle group..." aria-label="Search exercises">
              <select class="sort" aria-label="Sort exercises">
                <option value="name_asc">Name: A to Z</option>
                <option value="name_desc">Name: Z to A</option>
                <option value="muscle_group">Muscle group</option>
              </select>
              <button class="search-button" type="button">Search</button>
            </div>
            <p class="status" role="status" aria-live="polite">Loading exercises...</p>
            <div class="grid"></div>
            <div class="footer">
              <span class="page-label"></span>
              <div class="pager">
                <button class="previous" type="button" disabled>Previous</button>
                <button class="next" type="button">Next</button>
              </div>
            </div>
            </div>
            <div class="panel panel-pricing" role="tabpanel" id="panel-pricing" aria-labelledby="tab-pricing" hidden>
              <p class="status pricing-status" role="status" aria-live="polite">Loading pricing...</p>
              <div class="pricing-grid"></div>
              <div class="footer"><span class="pricing-note"></span></div>
            </div>
          </section>
        `;
        // The Pricing tab only exists when an API key was supplied.
        this.shadowRoot.querySelector(".tab-pricing").hidden = !apiKey;
      }

      connectedCallback() {
        this.shadowRoot.querySelector(".tab-exercises").addEventListener("click", () => this.selectTab("exercises"));
        this.shadowRoot.querySelector(".tab-pricing").addEventListener("click", () => this.selectTab("pricing"));
        this.shadowRoot.querySelector(".search-button").addEventListener("click", () => this.applySearch());
        this.shadowRoot.querySelector(".search").addEventListener("keydown", event => {
          if (event.key === "Enter") this.applySearch();
        });
        this.shadowRoot.querySelector(".sort").addEventListener("change", event => {
          this.sort = event.currentTarget.value;
          this.page = 1;
          this.load();
        });
        this.shadowRoot.querySelector(".previous").addEventListener("click", () => {
          if (this.page > 1) { this.page--; this.load(); }
        });
        this.shadowRoot.querySelector(".next").addEventListener("click", () => {
          this.page++;
          this.load();
        });
        this.load();
      }

      selectTab(name) {
        if (name === "pricing" && !apiKey) return;
        this.tab = name;
        const root = this.shadowRoot;
        root.querySelector(".tab-exercises").setAttribute("aria-selected", String(name === "exercises"));
        root.querySelector(".tab-pricing").setAttribute("aria-selected", String(name === "pricing"));
        root.querySelector(".panel-exercises").hidden = name !== "exercises";
        root.querySelector(".panel-pricing").hidden = name !== "pricing";
        if (name === "pricing" && !this.pricingLoaded) this.loadPricing();
      }

      formatMoney(amount, currency) {
        try {
          return new Intl.NumberFormat("en-PH", {
            style: "currency",
            currency: currency || "PHP",
            maximumFractionDigits: 0
          }).format(amount);
        } catch (e) {
          return `${currency || "PHP"} ${Math.round(amount)}`;
        }
      }

      formatDuration(days) {
        if (days % 365 === 0) { const y = days / 365; return `${y} year${y > 1 ? "s" : ""}`; }
        if (days % 30 === 0) { const m = days / 30; return `${m} month${m > 1 ? "s" : ""}`; }
        return `${days} days`;
      }

      async loadPricing() {
        if (this.pricingLoading) return;
        this.pricingLoading = true;

        const status = this.shadowRoot.querySelector(".pricing-status");
        const grid = this.shadowRoot.querySelector(".pricing-grid");
        const note = this.shadowRoot.querySelector(".pricing-note");
        status.hidden = false;
        status.className = "status pricing-status";
        status.textContent = "Loading pricing...";
        grid.replaceChildren();
        note.textContent = "";

        try {
          const response = await fetch(new URL(pricingUrl, window.location.href).toString(), {
            method: "GET",
            headers: { "X-API-Key": apiKey },
            mode: "cors"
          });
          const payload = await response.json().catch(() => ({}));

          if (!response.ok) {
            throw new Error(payload.error || `Pricing request failed (${response.status}).`);
          }
          if (!Array.isArray(payload.plans)) {
            throw new Error("The API response is missing its plans array.");
          }

          if (payload.plans.length === 0) {
            status.textContent = "No membership plans are available.";
            return;
          }

          const bestSavings = Math.max(...payload.plans.map(plan => plan.savings_percent || 0));
          payload.plans.forEach(plan => {
            grid.appendChild(this.createPlanCard(plan, bestSavings > 0 && plan.savings_percent === bestSavings));
          });
          status.hidden = true;
          note.textContent = "Prices in Philippine pesos (PHP). Provided by the GymTrack API.";
          this.pricingLoaded = true;
        } catch (error) {
          status.hidden = false;
          status.className = "status pricing-status error";
          status.textContent = error.message || "Unable to load pricing.";
        } finally {
          this.pricingLoading = false;
        }
      }

      createPlanCard(plan, isBest) {
        const card = document.createElement("article");
        card.className = "plan" + (isBest ? " best" : "");

        if (isBest) {
          const badge = document.createElement("span");
          badge.className = "badge";
          badge.textContent = "Best value";
          card.appendChild(badge);
        }

        const name = document.createElement("h3");
        name.textContent = plan.name || "Membership";

        const price = document.createElement("p");
        price.className = "price";
        price.textContent = this.formatMoney(plan.price, plan.currency);

        const duration = document.createElement("p");
        duration.className = "duration";
        duration.textContent = `for ${this.formatDuration(plan.duration_days)}`;

        const list = document.createElement("ul");
        const perMonth = document.createElement("li");
        const label = document.createElement("strong");
        label.textContent = this.formatMoney(plan.price_per_month, plan.currency);
        perMonth.append(label, " per month");
        list.appendChild(perMonth);

        const days = document.createElement("li");
        days.textContent = `${plan.duration_days} days of access`;
        list.appendChild(days);

        if (plan.savings_percent > 0) {
          const save = document.createElement("li");
          save.className = "save";
          save.textContent = `Save ${plan.savings_percent}% vs. monthly`;
          list.appendChild(save);
        }

        card.append(name, price, duration, list);
        return card;
      }

      applySearch() {
        this.query = this.shadowRoot.querySelector(".search").value.trim();
        this.page = 1;
        this.load();
      }

      async load() {
        if (this.loading) return;
        this.loading = true;

        const status = this.shadowRoot.querySelector(".status");
        const grid = this.shadowRoot.querySelector(".grid");
        status.hidden = false;
        status.className = "status";
        status.textContent = "Loading exercises...";
        grid.replaceChildren();

        try {
          const url = new URL(apiUrl, window.location.href);
          if (this.query) url.searchParams.set("q", this.query);
          url.searchParams.set("sort", this.sort);
          url.searchParams.set("page", String(this.page));

          const response = await fetch(url.toString(), {
            method: "GET",
            headers: { "X-API-Key": apiKey },
            mode: "cors"
          });
          const payload = await response.json().catch(() => ({}));

          if (!response.ok) {
            throw new Error(payload.error || `API request failed (${response.status}).`);
          }
          if (!Array.isArray(payload.items)) {
            throw new Error("The API response is missing its items array.");
          }

          payload.items.forEach(item => grid.appendChild(this.createCard(item)));

          if (payload.items.length === 0) {
            status.hidden = false;
            status.textContent = "No exercises found. Try another search.";
          } else {
            status.hidden = true;
          }

          this.shadowRoot.querySelector(".page-label").textContent =
            `Page ${this.page} · ${payload.items.length} exercise(s)`;
          this.shadowRoot.querySelector(".previous").disabled = this.page <= 1;
          this.shadowRoot.querySelector(".next").disabled = payload.items.length < 12;
        } catch (error) {
          status.hidden = false;
          status.className = "status error";
          status.textContent = error.message || "Unable to load exercises.";
          this.shadowRoot.querySelector(".page-label").textContent = "";
          this.shadowRoot.querySelector(".previous").disabled = this.page <= 1;
          this.shadowRoot.querySelector(".next").disabled = true;
        } finally {
          this.loading = false;
        }
      }

      createCard(item) {
        const card = document.createElement("article");
        card.className = "card";

        if (item.image) {
          const image = document.createElement("img");
          image.src = item.image;
          image.alt = item.title ? `${item.title} exercise` : "Exercise";
          image.loading = "lazy";
          image.addEventListener("error", () => image.remove(), { once: true });
          card.appendChild(image);
        }

        const content = document.createElement("div");
        content.className = "content";

        const tag = document.createElement("span");
        tag.className = "tag";
        tag.textContent = item.category || "Exercise";

        const title = document.createElement("h3");
        title.textContent = item.title || "Untitled exercise";

        const description = document.createElement("p");
        description.className = "description";
        description.textContent = item.description || "No description available.";

        const bottom = document.createElement("div");
        bottom.className = "bottom";

        const id = document.createElement("span");
        id.className = "id";
        id.textContent = `Exercise #${item.id}`;

        const link = document.createElement("a");
        link.href = item.link || "#";
        link.textContent = "Open GymTrack ↗";
        link.target = "_blank";
        link.rel = "noopener noreferrer";

        bottom.append(id, link);
        content.append(tag, title, description, bottom);
        card.appendChild(content);
        return card;
      }
    }

    customElements.define("gymtrack-widget", GymTrackWidget);
  }

  const mountWidget = () => {
    const target = targetSelector ? document.querySelector(targetSelector) : document.body;
    if (!target) {
      console.error("[GymTrack Widget] The data-target element was not found.");
      return;
    }
    if (target.querySelector("gymtrack-widget")) return;
    target.appendChild(document.createElement("gymtrack-widget"));
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mountWidget, { once: true });
  } else {
    mountWidget();
  }
})();
