// GymTrack navbar session state and member profile editor.
document.addEventListener("DOMContentLoaded", () => {
  const current = location.pathname.split("/").pop() || "index.html";

  document.querySelectorAll(".navbar-list a").forEach((link) => {
    if (link.getAttribute("href") === current) {
      link.classList.add("active");
      link.setAttribute("aria-current", "page");
    }
  });

  // Load the profile stylesheet on every page that uses nav.js.
  if (!document.querySelector('link[data-profile-styles]')) {
    const stylesheet = document.createElement("link");
    stylesheet.rel = "stylesheet";
    stylesheet.href = "styles/profile.css";
    stylesheet.dataset.profileStyles = "true";
    document.head.appendChild(stylesheet);
  }

  const profileSlot = document.querySelector(".user-profile");
  if (!profileSlot) return;

  const defaultAvatar = "Images/UserProfile.jpeg";
  const endpoint = (name) => `../backend/${name}.php`;

  function showMessage(message, isError = false) {
    let status = document.getElementById("profileNotice");
    if (!status) {
      status = document.createElement("div");
      status.id = "profileNotice";
      status.className = "profile-notice";
      document.body.appendChild(status);
    }
    status.textContent = message;
    status.classList.toggle("error", isError);
    status.classList.add("visible");
    window.setTimeout(() => status.classList.remove("visible"), 3200);
  }

  function createModal() {
    if (document.getElementById("memberProfileModal")) return;

    const modal = document.createElement("div");
    modal.id = "memberProfileModal";
    modal.className = "profile-modal";
    modal.setAttribute("aria-hidden", "true");
    modal.innerHTML = `
          <section class="profile-dialog" role="dialog" aria-modal="true" aria-labelledby="profileHeading">
            <button type="button" class="profile-close" aria-label="Close profile">&times;</button>
            <h2 id="profileHeading">My Profile</h2>
            <div class="profile-photo-area">
              <img id="profilePreview" src="${defaultAvatar}" alt="Profile picture">
              <label class="profile-upload-label" for="profilePictureInput">Change photo</label>
              <input id="profilePictureInput" type="file" accept="image/jpeg,image/png,image/webp">
              <small>JPG, PNG, or WebP · Maximum 2 MB</small>
            </div>
            <form id="memberProfileForm">
              <label for="profileName">Full name</label>
              <input id="profileName" name="name" type="text" maxlength="100" autocomplete="name" required>
              <label for="profileAddress">Address</label>
              <input id="profileAddress" name="address" type="text" maxlength="255" autocomplete="street-address">
              <label for="profileContact">Contact number</label>
              <input id="profileContact" name="contact_no" type="tel" maxlength="30">
              <label for="profileEmergency">Emergency contact number</label>
              <input id="profileEmergency" name="emergency_contact_no" type="tel" maxlength="30">
              <div class="profile-readonly">
                <p><strong>Membership:</strong> <span id="profileMembership">—</span></p>
                <p><strong>Starting date:</strong> <span id="profileStarting">—</span></p>
                <p><strong>Expiration date:</strong> <span id="profileExpiration">—</span></p>
              </div>
              <p id="profileFormMessage" class="profile-form-message" aria-live="polite"></p>
              <button class="profile-save-button" type="submit">Save changes</button>
              <a class="profile-logout" href="../backend/logout.php">Log out</a>
            </form>
          </section>`;
    document.body.appendChild(modal);

    modal.querySelector(".profile-close").addEventListener("click", closeModal);
    modal.addEventListener("click", (event) => {
      if (event.target === modal) closeModal();
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") closeModal();
    });

    document.getElementById("memberProfileForm").addEventListener("submit", saveProfile);
    document.getElementById("profilePictureInput").addEventListener("change", uploadPicture);
  }

  function closeModal() {
    const modal = document.getElementById("memberProfileModal");
    if (!modal) return;
    modal.classList.remove("open");
    modal.setAttribute("aria-hidden", "true");
    document.body.classList.remove("profile-modal-open");
  }

  async function openModal() {
    createModal();
    const modal = document.getElementById("memberProfileModal");
    modal.classList.add("open");
    modal.setAttribute("aria-hidden", "false");
    document.body.classList.add("profile-modal-open");

    const message = document.getElementById("profileFormMessage");
    message.textContent = "Loading profile...";
    try {
      const response = await fetch(endpoint("get_profile"), { credentials: "same-origin" });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || "Unable to load profile.");

      const p = result.profile;
      document.getElementById("profileName").value = p.name || "";
      document.getElementById("profileAddress").value = p.address || "";
      document.getElementById("profileContact").value = p.contact_no || "";
      document.getElementById("profileEmergency").value = p.emergency_contact_no || "";
      document.getElementById("profileMembership").textContent = p.type_name || "Not available";
      document.getElementById("profileStarting").textContent = p.starting_date || "—";
      document.getElementById("profileExpiration").textContent = p.expiration_date || "—";

      const imagePath = p.profile_picture || defaultAvatar;
      document.getElementById("profilePreview").src = imagePath;
      const avatar = profileSlot.querySelector("img");
      if (avatar) avatar.src = imagePath;

      message.textContent = "";
    } catch (error) {
      message.textContent = error.message;
      message.classList.add("error");
    }
  }

  async function saveProfile(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const message = document.getElementById("profileFormMessage");
    const data = Object.fromEntries(new FormData(form).entries());

    message.textContent = "Saving...";
    message.classList.remove("error");
    try {
      const response = await fetch(endpoint("update_profile"), {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data)
      });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || "Unable to save profile.");

      message.textContent = result.message;
      const avatar = profileSlot.querySelector("img");
      if (avatar) avatar.alt = `${result.member_name}'s profile`;
      const nameLink = profileSlot.querySelector(".profile-avatar-button");
      if (nameLink) nameLink.title = result.member_name;
    } catch (error) {
      message.textContent = error.message;
      message.classList.add("error");
    }
  }

  async function uploadPicture(event) {
    const file = event.target.files[0];
    if (!file) return;

    const message = document.getElementById("profileFormMessage");
    if (file.size > 2 * 1024 * 1024) {
      message.textContent = "Image must be 2 MB or smaller.";
      message.classList.add("error");
      event.target.value = "";
      return;
    }

    const formData = new FormData();
    formData.append("profile_picture", file);
    message.textContent = "Uploading photo...";
    message.classList.remove("error");

    try {
      const response = await fetch(endpoint("upload_profile_picture"), {
        method: "POST",
        credentials: "same-origin",
        body: formData
      });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || "Upload failed.");

      const imageUrl = `${result.profile_picture}?v=${Date.now()}`;
      document.getElementById("profilePreview").src = imageUrl;
      const avatar = profileSlot.querySelector("img");
      if (avatar) avatar.src = imageUrl;
      message.textContent = result.message;
    } catch (error) {
      message.textContent = error.message;
      message.classList.add("error");
    } finally {
      event.target.value = "";
    }
  }

  async function refreshNavbar() {
    try {
      const response = await fetch(endpoint("check_session"), {
        credentials: "same-origin",
        cache: "no-store"
      });
      
      const result = await response.json();

      profileSlot.replaceChildren();

      if (result.logged_in) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "profile-avatar-button";
        button.title = result.member_name || "My profile";
        button.setAttribute("aria-label", "Open my profile");
        const img = document.createElement("img");
        img.src = result.profile_picture || defaultAvatar;
        img.alt = "My profile";
        img.onerror = () => { img.src = defaultAvatar; };
        button.appendChild(img);
        button.addEventListener("click", openModal);
        profileSlot.appendChild(button);
        createModal();
      } else {
        const link = document.createElement("a");
        link.href = "index.php";
        link.className = "profile-login-link";
        link.textContent = "Login";
        profileSlot.appendChild(link);
      }
    } catch (error) {
      console.error("Unable to check GymTrack session:", error);
      // Keep a working login fallback if the session endpoint is unavailable.
      profileSlot.innerHTML = '<a class="profile-login-link" href="index.php">Login</a>';
    }
  }

  refreshNavbar();
});