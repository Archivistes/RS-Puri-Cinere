(() => {
  "use strict";
  const D = document;
  const q = (selector, root = D) => root.querySelector(selector);
  const qa = (selector, root = D) => Array.from(root.querySelectorAll(selector));
  const reducedMotion = matchMedia("(prefers-reduced-motion: reduce)");

  function enter(element, delay = 0) {
    if (!element || reducedMotion.matches || !element.animate) return;
    element.animate(
      [{ opacity: 0, transform: "translateY(7px)" }, { opacity: 1, transform: "translateY(0)" }],
      { duration: 290, delay, easing: "cubic-bezier(.22,1,.36,1)", fill: "backwards" }
    );
  }

  function count(element) {
    const total = Number(element.dataset.count);
    if (!total || reducedMotion.matches) return;
    const digits = Number(element.dataset.decimals) || 0;
    const suffix = element.dataset.countSuffix || "";
    const format = new Intl.NumberFormat("id-ID", { minimumFractionDigits: digits, maximumFractionDigits: digits });
    const start = performance.now();
    function tick(now) {
      const progress = reducedMotion.matches ? 1 : Math.min(1, (now - start) / 420);
      element.textContent = format.format(total * (1 - (1 - progress) ** 3)) + suffix;
      if (progress < 1) requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
  }

  qa("[data-enter]").forEach((element, index) => enter(element, Math.min(index * 23, 125)));
  qa("[data-count]").forEach(count);

  const plot = q(".trend-plot");
  if (plot) {
    const points = Number(plot.dataset.points);
    plot.style.setProperty("--points", String(points));
    plot.style.setProperty("--plot-width", points * (points <= 8 ? 36 : 24) + "px");
    qa("[data-height]", plot).forEach(element => { element.style.height = Number(element.dataset.height) + "%"; });
    qa("[data-delay]", plot).forEach(element => { element.style.setProperty("--bar-delay", Number(element.dataset.delay) + "ms"); });
    const figure = plot.closest(".trend-figure");
    figure.hidden = false;
    if (!reducedMotion.matches) figure.classList.add("chart-playing");
  }
  qa("[data-flex]").forEach(element => { element.style.flex = String(Number(element.dataset.flex)); });

  const password = q("#l-pass");
  const toggle = q("#pw-toggle");
  if (password && toggle) {
    toggle.hidden = false;
    toggle.addEventListener("click", () => {
      const visible = password.type === "password";
      password.type = visible ? "text" : "password";
      toggle.setAttribute("aria-pressed", String(visible));
      toggle.setAttribute("aria-label", visible ? "Sembunyikan kata sandi" : "Tampilkan kata sandi");
    });
    qa("[data-demo-account]").forEach(button => {
      button.addEventListener("click", () => {
        q("#l-user").value = button.dataset.demoAccount;
        password.focus();
      });
    });
  }

  qa("[data-submit-on-change]").forEach(input => {
    input.addEventListener("change", () => {
      if (input.type === "radio" && !input.checked) return;
      if (input.validity.valid) input.form.requestSubmit();
    });
  });

  qa("[data-report-toggle]").forEach(link => {
    link.addEventListener("click", event => {
      if (event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
      const row = D.getElementById(link.getAttribute("aria-controls"));
      if (!row) return;
      event.preventDefault();
      const open = row.hidden;
      row.hidden = !open;
      link.closest("tr").classList.toggle("is-open", open);
      link.setAttribute("aria-expanded", String(open));
      link.textContent = open ? "Tutup Detail" : "Lihat Detail";
      if (open) enter(q(".admin-detail", row));
    });
  });

  qa("[data-doctor-fields]").forEach(group => {
    const status = q("[data-attendance]", group);
    const patients = q("[data-patients]", group);
    const times = qa("[data-attendance-time]", group);
    function sync() {
      const absent = status.value !== "Hadir";
      if (absent) patients.value = "0";
      patients.readOnly = absent;
      for (const time of times) {
        if (absent) time.value = "";
        time.required = !absent;
        time.disabled = absent;
      }
    }
    status.addEventListener("change", sync);
    sync();
  });

  qa("[data-open-dialog]").forEach(button => {
    const dialog = D.getElementById(button.dataset.openDialog);
    if (!dialog || !dialog.showModal) return;
    button.hidden = false;
    const fallback = D.getElementById(button.dataset.openDialog + "-fallback");
    if (fallback) fallback.hidden = true;
    button.addEventListener("click", () => { dialog.showModal(); enter(dialog); });
    q("[data-close-dialog]", dialog).addEventListener("click", () => { dialog.close(); });
  });

  const range = q("[data-date-range]");
  if (range) {
    const error = q("[data-range-error]", range);
    range.addEventListener("input", () => { error.hidden = true; });
    range.addEventListener("submit", event => {
      if (range.elements.dari.value <= range.elements.sampai.value) return;
      event.preventDefault();
      error.hidden = false;
      range.elements.sampai.focus();
    });
  }
})();
