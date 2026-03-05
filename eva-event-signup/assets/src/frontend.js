(function () {
  function setFeedback(node, message, ok) {
    node.textContent = message || "";
    node.classList.remove("is-success", "is-error");
    if (!message) return;
    node.classList.add(ok ? "is-success" : "is-error");
  }

  document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("eva-event-signup-form");
    if (!form || !window.EVAEventSignup) return;

    var submit = form.querySelector('button[type="submit"]');
    var feedback = document.getElementById("eva-event-feedback");
    form.addEventListener("submit", function (event) {
      event.preventDefault();

      if (submit) submit.disabled = true;
      setFeedback(feedback, "", true);

      var participantsInput = form.querySelector('[name="participants"]');
      var participantsValue = participantsInput ? participantsInput.value : 0;

      var payload = {
        email: (form.querySelector('[name="email"]') || {}).value || "",
        participants: participantsValue,
        newsletter_optin: !!((form.querySelector('[name="newsletter_optin"]') || {}).checked),
        website: (form.querySelector('[name="website"]') || {}).value || "",
      };

      window
        .fetch(window.EVAEventSignup.restUrl, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
          },
          body: JSON.stringify(payload),
        })
        .then(function (response) {
          return response.json().catch(function () {
            return { ok: false, message: "Risposta del server non valida." };
          });
        })
        .then(function (result) {
          setFeedback(feedback, result.message || "Richiesta completata.", !!result.ok);
          if (result.ok) {
            form.reset();
            if (participantsInput && participantsInput.type !== "hidden") {
              participantsInput.value = 1;
            }
          }
        })
        .catch(function () {
          setFeedback(feedback, "Errore di rete. Riprova.", false);
        })
        .finally(function () {
          if (submit) submit.disabled = false;
        });
    });
  });
})();
