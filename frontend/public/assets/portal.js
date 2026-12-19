"use strict";

const themeStorageKey = "roadqa-theme";

function applyTheme(theme) {
  const isDark = theme === "dark";
  document.documentElement.dataset.theme = theme;
  const toggle = document.querySelector("#theme-toggle");
  if (toggle) {
    toggle.setAttribute("aria-checked", String(isDark));
    toggle.setAttribute("aria-label", "Dark mode");
    const label = toggle.querySelector(".theme-switch-label");
    if (label) label.textContent = isDark ? "Dark mode" : "Light mode";
  }
}

let savedTheme = "light";
try {
  const storedTheme = window.localStorage.getItem(themeStorageKey);
  if (storedTheme === "light" || storedTheme === "dark") savedTheme = storedTheme;
} catch (error) {
  console.warn("RoadQA could not read the saved appearance preference.", error);
}
applyTheme(savedTheme);

document.addEventListener("click", (event) => {
  if (!(event.target instanceof Element)) return;
  const toggle = event.target.closest("#theme-toggle");
  if (!toggle) return;

  const theme = toggle.getAttribute("aria-checked") === "true" ? "light" : "dark";
  applyTheme(theme);
  try {
    window.localStorage.setItem(themeStorageKey, theme);
  } catch (error) {
    console.warn("RoadQA could not save the appearance preference.", error);
  }
});

document.querySelectorAll(".copy-uuid").forEach((button) => {
  button.addEventListener("click", () => {
    const uuid = button.dataset.uuid;
    const input = document.querySelector('.segments-validate input[name="sample_uuid"]');
    if (!uuid || !input) return;
    input.value = uuid;
    input.focus();
    input.scrollIntoView({ behavior: "smooth", block: "center" });
  });
});

document.querySelectorAll(".assign-segments-sample").forEach((button) => {
  button.addEventListener("click", () => {
    const form = document.querySelector("#segments-task-form");
    if (!form) return;
    const datasetInput = form.querySelector('input[name="dataset"]');
    const uuidInput = form.querySelector('input[name="sample_uuid"]');
    if (!(datasetInput instanceof HTMLInputElement) || !(uuidInput instanceof HTMLInputElement)) return;
    if (!button.dataset.dataset || !button.dataset.uuid) return;

    datasetInput.value = button.dataset.dataset;
    uuidInput.value = button.dataset.uuid;
    uuidInput.focus();
    form.scrollIntoView({ behavior: "smooth", block: "center" });
  });
});
