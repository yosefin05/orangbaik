document.addEventListener("DOMContentLoaded", function () {
    const openBtn = document.getElementById("openPenggalangModal");
    const closeBtn = document.getElementById("closePenggalangModal");
    const modal = document.getElementById("penggalangModal");

    // Di mobile, ringkasan aktivitas ditempatkan tepat sebelum ajakan
    // bergabung sebagai fundraiser. Di desktop, ringkasan kembali ke panel profil.
    const summary = document.querySelector(".profile-quick-overview");
    const identity = document.querySelector(".profile-user");
    const sections = document.querySelector(".profile-sections");

    function placeFundraiserSummary() {
        if (!summary || !identity || !sections) return;

        if (window.matchMedia("(max-width: 768px)").matches) {
            const invitation = openBtn?.closest(".profile-menu-item")
                || Array.from(sections.querySelectorAll(".profile-menu-item"))
                    .find((item) => /jadi fundraiser|penggalang dana/i.test(item.textContent));

            if (invitation?.parentNode) {
                invitation.parentNode.insertBefore(summary, invitation);
            } else {
                sections.insertBefore(summary, sections.firstChild);
            }
        } else {
            identity.insertAdjacentElement("afterend", summary);
        }
    }

    placeFundraiserSummary();
    window.addEventListener("resize", placeFundraiserSummary);

    // Buka modal
    if (openBtn && modal) {
        openBtn.addEventListener("click", function (e) {
            e.preventDefault();
            modal.classList.add("active");
            document.body.style.overflow = "hidden";
        });
    }

    // Tutup modal
    if (closeBtn && modal) {
        closeBtn.addEventListener("click", function () {
            modal.classList.remove("active");
            document.body.style.overflow = "";
        });
    }

    // Klik area luar modal
    if (modal) {
        modal.addEventListener("click", function (e) {
            if (e.target === modal) {
                modal.classList.remove("active");
                document.body.style.overflow = "";
            }
        });
    }

    // Tombol ESC
    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && modal?.classList.contains("active")) {
            modal.classList.remove("active");
            document.body.style.overflow = "";
        }
    });

    window.addEventListener("pageshow", function (event) {
        if (event.persisted) window.location.reload();
    });
});
