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
