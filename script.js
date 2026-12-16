
document.addEventListener("DOMContentLoaded", function () {

    // Validate financial amounts before submitting forms
    const amountFields = document.querySelectorAll(
        'input[name="amount"], input[name="target_amount"], input[name="saved_amount"]'
    );

    amountFields.forEach(function (field) {

        field.addEventListener("input", function () {

            const amount = Number(field.value);

            if (field.value.trim() !== "" &&
                (!Number.isFinite(amount) || amount <= 0)) {

                field.setCustomValidity(
                    "Please enter an amount greater than zero."
                );

            } else {
                field.setCustomValidity("");
            }

        });

    });

    // Confirm before logging out
    const logoutLinks = document.querySelectorAll(".logout-link");

    logoutLinks.forEach(function (link) {

        link.addEventListener("click", function (event) {

            const confirmed = confirm(
                "Are you sure you want to log out?"
            );

            if (!confirmed) {
                event.preventDefault();
            }

        });

    });

});
