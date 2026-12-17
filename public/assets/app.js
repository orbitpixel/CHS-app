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
