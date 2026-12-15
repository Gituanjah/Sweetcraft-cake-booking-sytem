// index.js
document.addEventListener("DOMContentLoaded", () => {
    const passwordField = document.getElementById("passwordField");
    const togglePasswordIcon = document.getElementById("togglePasswordIcon");

    // 1. Password Visibility Toggle Function
    if (togglePasswordIcon && passwordField) {
        togglePasswordIcon.addEventListener("click", () => {
            const type = passwordField.getAttribute("type") === "password" ? "text" : "password";
            passwordField.setAttribute("type", type);
        });
    }

    // 2. Real-time Password Strength Color Controller
    if (passwordField) {
        passwordField.addEventListener("input", () => {
            const val = passwordField.value;
            let score = 0;

            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;

            const bars = [document.getElementById("bar1"), document.getElementById("bar2"), document.getElementById("bar3"), document.getElementById("bar4")];
            const txt = document.getElementById("strengthText");
            
            bars.forEach(b => { if(b) b.style.background = "rgba(255, 255, 255, 0.06)"; });

            if (val.length === 0) {
                if(txt) txt.textContent = "Strength";
                return;
            }

            const colors = ["#ef4444", "#f59e0b", "#3b82f6", "#ff0a85"];
            const labels = ["Weak", "Fair", "Good", "Strong"];

            for (let i = 0; i < score; i++) {
                if (bars[i]) bars[i].style.background = colors[score - 1];
            }
            if(txt) {
                txt.textContent = labels[score - 1] || "Weak";
                txt.style.color = colors[score - 1];
            }
        });
    }
});