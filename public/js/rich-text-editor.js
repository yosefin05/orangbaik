(function () {
    function sync(editor) {
        const field = editor.closest("[data-rich-text-editor]")?.querySelector("[data-rich-text-input]");
        if (field) field.value = editor.innerHTML;
    }

    function insertImage(editor, file) {
        if (!file || !["image/jpeg", "image/png", "image/webp"].includes(file.type)) return;
        if (file.size > 5 * 1024 * 1024) {
            window.alert("Ukuran gambar maksimal 5 MB.");
            return;
        }
        const reader = new FileReader();
        reader.onload = function (event) {
            const image = new Image();
            image.onload = function () {
                const maxDimension = 1200;
                const scale = Math.min(1, maxDimension / image.naturalWidth, maxDimension / image.naturalHeight);
                const canvas = document.createElement("canvas");
                canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                const context = canvas.getContext("2d");
                if (!context) return;
                context.drawImage(image, 0, 0, canvas.width, canvas.height);
                const outputType = file.type === "image/png" ? "image/png" : "image/jpeg";
                const dataUrl = canvas.toDataURL(outputType, 0.84);
                editor.focus();
                const selection = window.getSelection();
                const range = selection && selection.rangeCount ? selection.getRangeAt(0) : null;
                const img = document.createElement("img");
                img.src = dataUrl;
                img.alt = file.name.replace(/\.[^.]+$/, "").replace(/[-_]/g, " ");
                if (range && editor.contains(range.commonAncestorContainer)) {
                    range.deleteContents();
                    range.insertNode(img);
                } else {
                    editor.appendChild(img);
                }
                const paragraph = document.createElement("p");
                paragraph.innerHTML = "<br>";
                img.after(paragraph);
                sync(editor);
            };
            image.onerror = function () { window.alert("Gambar tidak dapat dibaca. Coba file JPG, PNG, atau WebP."); };
            image.src = event.target.result;
        };
        reader.readAsDataURL(file);
    }

    document.querySelectorAll("[data-rich-text-editor]").forEach(function (wrapper) {
        const editor = wrapper.querySelector(".rich-text-content");
        const input = wrapper.querySelector("[data-image-input]");
        const blockSelect = wrapper.querySelector("[data-format-block]");
        if (!editor || !input) return;

        editor.addEventListener("focus", function () {
            document.execCommand("defaultParagraphSeparator", false, "p");
        });

        wrapper.querySelectorAll("[data-command]").forEach(function (button) {
            button.addEventListener("mousedown", function (event) { event.preventDefault(); });
            button.addEventListener("click", function () {
                editor.focus();
                const command = button.dataset.command;
                if (command === "createLink") {
                    const url = window.prompt("Masukkan URL (https:// atau mailto:):");
                    if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) {
                        document.execCommand("createLink", false, url.trim());
                    } else if (url) {
                        window.alert("Gunakan tautan yang diawali https:// atau mailto:.");
                    }
                } else {
                    document.execCommand(command, false, null);
                }
                sync(editor);
            });
        });

        if (blockSelect) {
            blockSelect.addEventListener("change", function () {
                editor.focus();
                document.execCommand("formatBlock", false, blockSelect.value);
                sync(editor);
            });
        }

        wrapper.querySelector("[data-insert-image]")?.addEventListener("mousedown", function (event) { event.preventDefault(); });
        wrapper.querySelector("[data-insert-image]")?.addEventListener("click", function () { input.click(); });
        input.addEventListener("change", function () {
            Array.from(input.files || []).forEach(function (file) { insertImage(editor, file); });
            input.value = "";
        });
        editor.addEventListener("input", function () { sync(editor); });
        editor.addEventListener("keyup", function () { sync(editor); });
        editor.addEventListener("paste", function (event) {
            const files = Array.from(event.clipboardData?.files || []).filter(file => file.type.startsWith("image/"));
            if (!files.length) return;
            event.preventDefault();
            files.forEach(file => insertImage(editor, file));
        });
        editor.closest("form")?.addEventListener("submit", function () { sync(editor); });
        sync(editor);
    });
})();