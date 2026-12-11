"use strict";

// Fragments never reach the server access log. Remove the token from the visible URL
// before enabling the deliberate POST; do not submit automatically.
const token = window.location.hash.slice(1);
window.history.replaceState(null, "", window.location.pathname);
const field = document.getElementById("token");
const button = document.getElementById("confirmButton");
if (field && button && /^[a-f0-9]{64}$/.test(token)) {
    field.value = token;
    button.disabled = false;
}
