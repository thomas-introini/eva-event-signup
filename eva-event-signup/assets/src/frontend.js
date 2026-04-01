(function () {
  function setFeedback(node, message, ok) {
    node.textContent = message || "";
    node.classList.remove("is-success", "is-error");
    if (!message) return;
    node.classList.add(ok ? "is-success" : "is-error");
  }

  function isEmailValid(emailInput) {
    if (!emailInput) return false;
    if (!emailInput.value || !emailInput.value.trim()) return false;
    return emailInput.checkValidity();
  }

  function isParticipantsValid(participantsInput) {
    if (!participantsInput) return false;
    if (participantsInput.type === "hidden") return true;
    if (!participantsInput.value || !participantsInput.value.trim()) return false;
    return participantsInput.checkValidity();
  }

  document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("eva-event-signup-form");
    if (!form || !window.EVAEventSignup) return;

    var submit = form.querySelector('button[type="submit"]');
    var feedback = document.getElementById("eva-event-feedback");
    var emailInput = form.querySelector('[name="email"]');
    var participantsInput = form.querySelector('[name="participants"]');
    var newsletterInput = form.querySelector('[name="newsletter_optin"]');
    var isSubmitting = false;

    function isFormSubmittable() {
      if (!isEmailValid(emailInput)) return false;
      if (participantsInput && participantsInput.type !== "hidden") {
        return isParticipantsValid(participantsInput);
      }
      return !!(newsletterInput && newsletterInput.checked);
    }

    function updateSubmitState() {
      if (!submit) return;
      if (isSubmitting) {
        submit.disabled = true;
        return;
      }
      submit.disabled = !isFormSubmittable();
    }

    if (submit) submit.disabled = true;
    updateSubmitState();

    form.addEventListener("input", updateSubmitState);
    form.addEventListener("change", updateSubmitState);

    form.addEventListener("submit", function (event) {
      event.preventDefault();
      if (isSubmitting || !isFormSubmittable()) {
        updateSubmitState();
        return;
      }

      isSubmitting = true;
      updateSubmitState();
      setFeedback(feedback, "", true);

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
          isSubmitting = false;
          updateSubmitState();
        });
    });
  });
})();
