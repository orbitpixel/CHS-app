/* Progressive enhancement for regular application forms. */
jQuery(function ($) {
  $(document).on("submit", "form", function () {
    $(this).find("button[type=submit], button:not([type])").prop("disabled", true);
  });
  // Restore buttons after back/forward cache navigation.
  $(window).on("pageshow", function () {
    $("form button[type=submit], form button:not([type])").prop("disabled", false);
  });
});

/* The native capture input opens the phone camera when supported; preview is local. */
jQuery(function ($) {
  const inputs = $("#visitor_photo, #visitor_camera");
  const syncPhoto = function () {
    inputs.each(function () { this.required = false; });
    if (!inputs.toArray().some(input => input.files && input.files.length)) {
      $("#visitor_photo").prop("required", true);
    }
  };
  syncPhoto();
  inputs.on("change", function () {
    if (this.files && this.files.length) inputs.not(this).val("").each(function () { this.setCustomValidity(""); });
    syncPhoto();
    const file = this.files && this.files[0];
    const preview = $("#visitor-photo-preview");
    preview.prop("hidden", true).removeAttr("src");
    this.setCustomValidity("");
    if (!file) return;
    if (file.size > 8 * 1024 * 1024) {
      this.setCustomValidity("Choose a photo up to 8 MB.");
      return;
    }
    this.setCustomValidity("");
    const reader = new FileReader();
    const input = this;
    reader.onload = function () {
      if (input.files[0] !== file) return;
      preview.attr("src", reader.result).prop("hidden", false);
    };
    reader.readAsDataURL(file);
  });
});

/* View an authorized photo without navigating away from the visitor log. */
jQuery(function ($) {
  const dialog = document.getElementById("visitor-photo-dialog");
  if (!dialog || typeof dialog.showModal !== "function") return;
  const image = document.getElementById("visitor-photo-full");
  const status = document.getElementById("visitor-photo-dialog-status");
  const title = document.getElementById("visitor-photo-dialog-title");
  const closeButton = dialog.querySelector(".visitor-photo-close");
  let trigger = null;

  image.addEventListener("load", function () {
    if (!dialog.open) return;
    image.hidden = false;
    status.hidden = true;
  });
  image.addEventListener("error", function () {
    if (!dialog.open) return;
    image.hidden = true;
    status.textContent = "Unable to load the photo. Close and try again.";
    status.hidden = false;
  });

  $(document).on("click", "a.visitor-photo-link", function (event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0) return;
    if (dialog.open) return;
    event.preventDefault();
    trigger = this;
    const name = this.dataset.visitorName || "";
    title.textContent = name ? "Visitor photo — " + name : "Visitor photo";
    image.alt = name ? "Check-in photo for " + name : "Visitor check-in photo";
    image.hidden = true;
    status.textContent = "Loading photo…";
    status.hidden = false;
    dialog.showModal();
    document.body.classList.add("visitor-photo-open");
    image.src = this.href;
    closeButton.focus();
  });
  closeButton.addEventListener("click", function () { dialog.close(); });
  dialog.addEventListener("click", function (event) {
    if (event.target === dialog) dialog.close();
  });
  dialog.addEventListener("close", function () {
    document.body.classList.remove("visitor-photo-open");
    image.hidden = true;
    image.removeAttribute("src");
    if (trigger && document.contains(trigger)) trigger.focus();
    trigger = null;
  });
});

/* Keep the check-in form intact when the notification queue changes. */
jQuery(function ($) {
  const destination = $("#destination");
  const property = $("#unit_id");
  if (destination.length && property.length) {
    const syncDestination = function () {
      const other = !property.val();
      destination.prop("required", other).prop("disabled", !other).closest(".mb-3").toggle(other);
    };
    property.on("change", syncDestination);
    syncDestination();
  }

  const region = document.getElementById("visitor-attention");
  if (!region) return;
  const error = document.getElementById("visitor-alert-error");
  const countBadge = document.getElementById("visitor-notification-count");
  const notificationMenu = region.closest("details");
  if (notificationMenu) {
    notificationMenu.addEventListener("toggle", function () {
      if (notificationMenu.open) refreshAlerts();
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && notificationMenu.open) {
        notificationMenu.open = false;
        notificationMenu.querySelector("summary").focus();
      }
    });
    document.addEventListener("click", function (event) {
      if (notificationMenu.open && !notificationMenu.contains(event.target)) notificationMenu.open = false;
    });
  }
  let busy = false;
  let lastHtml = region.innerHTML;
  async function refreshAlerts() {
    if (busy || document.hidden || region.contains(document.activeElement)) return;
    busy = true;
    try {
      const response = await fetch(region.dataset.url, {cache: "no-store", credentials: "same-origin"});
      if (!response.ok) throw new Error("Notification request failed");
      const log = document.getElementById("security-visitor-log");
      if (log && response.headers.get("X-CHS-Visit-Date") !== log.dataset.date) {
        log.hidden = true;
        document.getElementById("visitor-day-changed").hidden = false;
      }
      const html = await response.text();
      if (!html.startsWith('<section class="panel p-3 mb-4 visitor-attention">')) throw new Error("Unexpected response");
      if (html !== lastHtml && !region.contains(document.activeElement)) {
        region.innerHTML = html;
        lastHtml = html;
      }
      const count = response.headers.get("X-CHS-Notification-Count");
      if (countBadge && count !== null && /^\d+$/.test(count)) {
        if (countBadge.textContent !== count) countBadge.textContent = count;
        countBadge.classList.toggle("text-bg-warning", Number(count) > 0);
        countBadge.classList.toggle("text-bg-secondary", Number(count) === 0);
      }
      error.hidden = true;
    } catch (_) {
      error.hidden = false;
    } finally {
      busy = false;
    }
  }
  window.setInterval(refreshAlerts, 30000);
  document.addEventListener("visibilitychange", refreshAlerts);
});

/* Flats require an explicit wing; shops/other units may leave it unset. */
jQuery(function ($) {
  const type = $("#unit_type");
  if (!type.length) return;
  function syncPropertyFields() {
    const isFlat = type.val() === "flat";
    $("#wing").prop("required", isFlat);
  }
  type.on("change", syncPropertyFields);
  syncPropertyFields();
});

/* Mobile management navigation is non-modal and remains usable without JavaScript. */
jQuery(function () {
  const shell = document.body;
  const trigger = document.getElementById("admin-menu-toggle");
  const sidebar = document.getElementById("admin-sidebar");
  if (!trigger || !sidebar) return;
  const desktop = window.matchMedia("(min-width: 992px)");
  function setOpen(open, restoreFocus) {
    shell.classList.toggle("admin-nav-open", open);
    trigger.setAttribute("aria-expanded", String(open));
    if (restoreFocus && !desktop.matches) trigger.focus();
  }
  shell.classList.add("admin-enhanced");
  trigger.hidden = false;
  trigger.addEventListener("click", function () {
    setOpen(!shell.classList.contains("admin-nav-open"), false);
  });
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && shell.classList.contains("admin-nav-open")) setOpen(false, true);
  });
  sidebar.addEventListener("click", function (event) {
    if (!desktop.matches && event.target.closest("a")) setOpen(false, false);
  });
  desktop.addEventListener("change", function () { setOpen(false, false); });
});

/* Server enforces the absolute four-hour login; leave even an idle open page. */
jQuery(function () {
  const raw = document.body.dataset.sessionRemaining;
  if (raw === undefined || !/^\d+$/.test(raw)) return;
  const deadline = Date.now() + (Number(raw) + 1) * 1000;
  let timer;
  function checkSession() {
    clearTimeout(timer);
    const left = deadline - Date.now();
    if (left <= 0) {
      window.location.replace("index.php?expired=1");
      return;
    }
    timer = setTimeout(checkSession, left);
  }
  checkSession();
  document.addEventListener("visibilitychange", checkSession);
  window.addEventListener("pageshow", checkSession);
});

/* Show only the current tenants belonging to the selected flat owner. */
jQuery(function ($) {
  const owner = $("#owner_id");
  const tenant = $("#tenant_id");
  const options = tenant.find("option[data-parking-owner]");
  if (!owner.length || !options.length) return;
  function filterParkingTenants() {
    const selected = String(owner.val() || "");
    options.each(function () {
      const allowed = this.dataset.parkingOwner === selected;
      this.hidden = !allowed;
      this.disabled = !allowed;
      if (!allowed && this.selected) tenant.val("");
    });
  }
  owner.on("change", filterParkingTenants);
  filterParkingTenants();
});

// Bootstrap accordion markup/styles; use the existing local jQuery instead
// of loading another JavaScript bundle. Panels expand independently.
jQuery(function ($) {
  $("[data-registration-accordion] [data-registration-section]").each(function () {
    const section = this;
    const button = section.querySelector("[data-registration-toggle]");
    const panel = section.querySelector(".accordion-collapse");
    function setExpanded(expanded) {
      button.setAttribute("aria-expanded", String(expanded));
      button.classList.toggle("collapsed", !expanded);
      panel.classList.toggle("show", expanded);
    }
    setExpanded(section.dataset.registrationExpanded === "true");
    button.disabled = false;
    button.addEventListener("click", () => setExpanded(button.getAttribute("aria-expanded") !== "true"));
    // Reveal invalid controls (e.g. a mistyped optional email) before the
    // browser focuses them, even if the user has closed that panel.
    panel.addEventListener("invalid", () => setExpanded(true), true);
  });
});

// Repeat optional household fields on both owner registration forms.
jQuery(function ($) {
  $(document).on("click", "[data-add-registration-row]", function () {
    const section = this.closest("[data-registration-section]");
    const rows = section.querySelector("[data-registration-rows]");
    const taken = Array.from(rows.children, row => Number(row.dataset.registrationRow));
    const index = Array.from({length: 10}, (_, i) => i).find(i => !taken.includes(i));
    if (index === undefined) return;
    const template = section.querySelector("[data-registration-template]");
    rows.insertAdjacentHTML("beforeend", template.innerHTML.replaceAll("__INDEX__", String(index)));
    rows.lastElementChild.querySelector("input,select")?.focus();
    this.disabled = rows.children.length >= 10;
  });
  $(document).on("click", "[data-remove-registration-row]", function () {
    const row = this.closest("[data-registration-row]");
    const section = row.closest("[data-registration-section]");
    const rows = section.querySelector("[data-registration-rows]");
    if (rows.children.length > 1) row.remove();
    else row.querySelectorAll("input,select").forEach(input => {
      if (input.tagName === "SELECT") input.selectedIndex = 0;
      else input.value = "";
    });
    section.querySelector("[data-add-registration-row]").disabled = false;
  });
});

/* Owner navigation uses ordinary links and a native details popover. */
jQuery(function ($) {
  const header=document.querySelector("[data-owner-header]");
  if (!header) return;
  const toggle=header.querySelector(".owner-menu-toggle");
  const notices=header.querySelector(".owner-notifications");
  const trigger=notices.querySelector("summary");
  const mobile=window.matchMedia("(max-width:991px)");
  const setMenu=(open)=>{
    header.dataset.menuOpen=String(open);
    toggle.setAttribute("aria-expanded",String(open));
  };
  header.dataset.enhanced="true";
  setMenu(!mobile.matches);
  const sync=()=>setMenu(!mobile.matches);
  if (mobile.addEventListener) mobile.addEventListener("change",sync);
  else mobile.addListener(sync);
  toggle.addEventListener("click",()=>{
    notices.open=false;
    setMenu(header.dataset.menuOpen!=="true");
  });
  notices.addEventListener("toggle",()=>{
    if(notices.open&&mobile.matches) setMenu(false);
  });
  document.addEventListener("click",event=>{
    if(notices.open&&!notices.contains(event.target)) notices.open=false;
  });
  document.addEventListener("keydown",event=>{
    if(event.key!=="Escape") return;
    if(notices.open){notices.open=false;trigger.focus();}
    else if(mobile.matches&&header.dataset.menuOpen==="true"){setMenu(false);toggle.focus();}
  });
});

/* Refresh the society-scoped approval notification without reloading forms. */
jQuery(function () {
  const alert = document.getElementById("admin-owner-alert");
  if (!alert) return;
  const badge = alert.querySelector(".admin-approval-count");
  const status = document.getElementById("admin-owner-alert-status");
  let busy = false;
  async function refresh() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const response = await fetch(alert.dataset.url, { credentials: "same-origin", cache: "no-store" });
      if (!response.ok) return;
      const data = await response.json();
      if (String(data.society_id) !== alert.dataset.societyId || !Number.isSafeInteger(data.count) || data.count < 0) return;
      badge.textContent = data.count > 99 ? "99+" : String(data.count);
      badge.hidden = data.count === 0;
      alert.setAttribute("aria-label", "Pending owner approvals: " + data.count);
      if (status.textContent !== data.count + " pending owner approvals") status.textContent = data.count + " pending owner approvals";
    } catch (_) {
      // Keep the last successful count; the approval queue remains accessible.
    } finally {
      busy = false;
    }
  }
  window.setInterval(refresh, 15000);
  document.addEventListener("visibilitychange", refresh);
});


// The catalog is supplied by the server; filters only show matching configured flats.
jQuery(function () {
  const picker = document.getElementById("owner-flat-picker");
  if (!picker) return;
  const wing = picker.querySelector("#wing");
  const flat = picker.querySelector("#flat_number");
  const rows = JSON.parse(picker.dataset.flats);
  const initialFlat = flat.value;
  function fill(select, prompt, items, selected) {
    select.replaceChildren(new Option(prompt, ""));
    for (const [value, label] of items) select.add(new Option(label, value));
    if (items.some(([value]) => value === selected)) select.value = selected;
    select.disabled = items.length === 0;
  }
  function flats(selected = "") {
    const values = wing.value ? [...new Set(rows.filter(r => String(r.wing) === wing.value).map(r => String(r.flat_number)))] : [];
    values.sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
    fill(flat, "Select flat", values.map(v => [v, v]), selected);
    // Disabled dependent fields cannot validate a form. Keep required prompts enabled when empty.
    flat.disabled = false;
  }
  wing.addEventListener("change", () => flats());
  flats(initialFlat);
});
