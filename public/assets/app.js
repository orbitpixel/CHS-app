/* Progressive enhancement for regular application forms. */
jQuery(function ($) {
  $("form").on("submit", function () {
    $(this).find("button[type=submit], button:not([type])").prop("disabled", true);
  });
  // Restore buttons after back/forward cache navigation.
  $(window).on("pageshow", function () {
    $("form button[type=submit], form button:not([type])").prop("disabled", false);
  });
});

/* The native capture input opens the phone camera when supported; preview is local. */
jQuery(function ($) {
  $("#visitor_photo").on("change", function () {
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
