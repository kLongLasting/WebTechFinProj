
document.addEventListener("DOMContentLoaded", () => {
    console.log("GymTrack login.js loaded successfully.");

    const form = document.getElementById("loginForm");
    const memberNameInput = document.getElementById("member_name");
    const passwordInput = document.getElementById("password");
    const message = document.getElementById("formMessage");
    const rememberInput = document.getElementById("remember_me");

    if (!form || !memberNameInput || !passwordInput || !message) {
        console.error("Login form elements are missing.");
        return;
    }

    form.addEventListener("submit", async (event) => {
        event.preventDefault();

        const memberName = memberNameInput.value.trim();
        const password = passwordInput.value;

        if (!memberName || !password) {
            message.textContent = "Enter your member name and password.";
            message.className = "form-message error";
            (!memberName ? memberNameInput : passwordInput).focus();
            return;
        }

        message.textContent = "Logging in...";
        message.className = "form-message";

        try {
            const response = await fetch("../backend/login.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                credentials: "same-origin",
                body: JSON.stringify({
                    member_name: memberName,
                    password: password,
                    remember_me: rememberInput ? rememberInput.checked : false
                })
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                message.textContent =
                    result.message || "Invalid member name or password.";
                message.className = "form-message error";
                return;
            }

            message.textContent = "Member login successful!";
            message.className = "form-message success";

            window.location.href = "home.html";

        } catch (error) {
            console.error("Login error:", error);

            message.textContent =
                "Unable to connect to the server. Please try again.";
            message.className = "form-message error";
        }
    });
});
