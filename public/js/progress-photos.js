
document.addEventListener("DOMContentLoaded", () => {

    const uploadForm = document.getElementById("photo-upload-form");
    const photoInput = document.getElementById("progress-photo-input");
    const previewContainer = document.getElementById("photo-preview-container");
    const photoPreview = document.getElementById("photo-preview");
    const photoName = document.getElementById("selected-photo-name");
    const descriptionInput = document.getElementById("photo-description");
    const uploadButton = document.getElementById("upload-photo-btn");
    const message = document.getElementById("photo-upload-message");
    const gallery = document.getElementById("fitness-photo-gallery");
    const emptyMessage = document.getElementById("no-photos-message");

    const MAX_SIZE = 5 * 1024 * 1024;

    const allowedTypes = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    let previewUrl = null;

    // Display selected photo
    photoInput.addEventListener("change", () => {

        const file = photoInput.files[0];

        if (!file) return;

        if (!allowedTypes.includes(file.type)) {
            alert("Only JPG, PNG, and WEBP photos are allowed.");
            photoInput.value = "";
            return;
        }

        if (file.size > MAX_SIZE) {
            alert("Photo must not exceed 5MB.");
            photoInput.value = "";
            return;
        }

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(file);

        photoPreview.src = previewUrl;
        photoName.textContent = file.name;
        previewContainer.hidden = false;
    });


    // Upload photo
    uploadForm.addEventListener("submit", async (e) => {

        e.preventDefault();

        const file = photoInput.files[0];

        if (!file) {
            message.textContent = "Please select a photo first.";
            return;
        }

        if (!allowedTypes.includes(file.type) || file.size > MAX_SIZE) {
            message.textContent = "Please select a valid photo under 5MB.";
            return;
        }

        const formData = new FormData(uploadForm);

        uploadButton.disabled = true;
        uploadButton.textContent = "Uploading...";
        message.textContent = "";

        try {

        const response = await fetch("../backend/upload_progress_photo.php", {
    method: "POST",
    body: formData
});

const responseText = await response.text();

console.log("Response status:", response.status);
console.log("Raw PHP response:", responseText);

let result;

try {
    result = JSON.parse(responseText);
} catch (error) {
    console.error("PHP did not return valid JSON:", error);
    message.textContent = "Server error. Check the browser console.";
    return;
}

console.log("Upload result:", result);

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Upload failed.");
            }

            message.textContent = result.message;
            message.style.color = "#4caf50";

            uploadForm.reset();
            previewContainer.hidden = true;

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = null;
            }

            await loadProgressPhotos();

        } catch (error) {

            message.textContent = error.message;
            message.style.color = "#ff5555";

        } finally {

            uploadButton.disabled = false;
            uploadButton.textContent = "Upload Photo";

        }
    });


    // Load uploaded photos
    async function loadProgressPhotos() {

        try {

            const response = await fetch("../backend/get_progress_photos.php");

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Unable to load photos.");
            }

            gallery.replaceChildren();

            const photos = result.photos;

            emptyMessage.hidden = photos.length !== 0;

            photos.forEach(photo => {

                const card = document.createElement("div");
                card.className = "fitness-photo-card";

                const image = document.createElement("img");
                image.src = `../backend/view_progress_photo.php?id=${encodeURIComponent(photo.photo_id)}`;
                image.alt = "Fitness journey progress photo";
                image.loading = "lazy";

                const info = document.createElement("div");
                info.className = "fitness-photo-info";

                const date = document.createElement("span");
                date.className = "fitness-photo-date";

                date.textContent = new Date(
                    photo.upload_date.replace(" ", "T")
                ).toLocaleDateString();

                const description = document.createElement("p");
                description.textContent = photo.description || "My fitness journey";

                const deleteButton = document.createElement("button");
                deleteButton.type = "button";
                deleteButton.className = "delete-photo-btn";
                deleteButton.textContent = "Delete Photo";

                deleteButton.addEventListener("click", () => {
                    deleteProgressPhoto(photo.photo_id);
                });

                info.append(date, description, deleteButton);
                card.append(image, info);

                gallery.appendChild(card);

            });

        } catch (error) {

            emptyMessage.hidden = true;
            emptyMessage.textContent = error.message;

        }
    }


    // Delete photo
    async function deleteProgressPhoto(photoId) {

        const confirmed = confirm(
            "Are you sure you want to delete this fitness journey photo?"
        );

        if (!confirmed) return;

        try {

            const response = await fetch("../backend/delete_progress_photo.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    photo_id: photoId
                })
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Unable to delete photo.");
            }

            await loadProgressPhotos();

        } catch (error) {

            alert(error.message);

        }
    }


    // Automatically load saved photos
    loadProgressPhotos();

});
