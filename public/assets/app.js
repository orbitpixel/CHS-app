/* Progressive enhancement: without JavaScript, the complete installation form is usable. */
jQuery(function ($) {
  const form = $("#installer-form");
  if (!form.length) return;
  let index = 0;
  const sections = form.find("[data-step]");
  const last = sections.length - 1;
  function render() {
    sections.each(function (i) { $(this).prop("hidden", i !== index); });
    $("[data-step-label]").each(function (i) { $(this).attr("aria-current", i === index ? "step" : null); });
    $("#prev-step").prop("hidden", index === 0);
    $("#next-step").prop("hidden", index === last);
    $("#install-submit").prop("hidden", index !== last);
    if (index === last) {
      $("[data-summary]").each(function () { $(this).text(form.find("[name='" + $(this).data("summary") + "']").val()); });
    }
  }
  $("#next-step").on("click", function () {
    const inputs = sections.eq(index).find("input,select");
    for (const input of inputs) if (!input.reportValidity()) return;
    if (index === 2 && $("#password").val() !== $("#confirm_password").val()) {
      $("#confirm_password")[0].setCustomValidity("Passwords must match.");
      $("#confirm_password")[0].reportValidity(); return;
    }
    index = Math.min(index + 1, last); render();
  });
  $("#confirm_password,#password").on("input", function () { $("#confirm_password")[0].setCustomValidity(""); });
  $("#prev-step").on("click", function () { index = Math.max(index - 1, 0); render(); });
  $("#society_name").on("input", function () {
    if (!$("#society_slug").data("edited")) $("#society_slug").val($(this).val().toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 50));
  });
  $("#society_slug").on("input", function () { $(this).data("edited", true); });
  form.on("submit", function (e) {
    if (index < last) { e.preventDefault(); $("#next-step").trigger("click"); return; }
    for (const input of form.find("input,select")) {
      if (!input.checkValidity()) { e.preventDefault(); index = Number($(input).closest("[data-step]").data("step")); render(); input.reportValidity(); return; }
    }
  });
  render();
});
