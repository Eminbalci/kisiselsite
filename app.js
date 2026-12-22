document.addEventListener("DOMContentLoaded", () => {
    // 1. Animate skill bars when in view
    const skillBars = document.querySelectorAll(".skill-fill");

    const animateSkills = () => {
        skillBars.forEach(bar => {
            const rect = bar.getBoundingClientRect();
            const windowHeight = window.innerHeight || document.documentElement.clientHeight;
            if (rect.top <= windowHeight - 40 && rect.bottom >= 0) {
                const percent = bar.getAttribute("data-percent");
                bar.style.width = `${percent}%`;
            }
        });
    };

    // 2. Sticky Navbar Scroll State
    const navbar = document.getElementById("main-nav");
    const handleNavbarScroll = () => {
        if (!navbar) return;
        navbar.classList.toggle("scrolled", window.scrollY > 24);
    };

    // 3. Theme Toggle (Dark / Light Mode) with SVG icon swap
    const themeToggleBtn = document.getElementById("theme-toggle");
    if (themeToggleBtn) {
        const sunSvg = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
        const moonSvg = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>';

        const updateIcon = (isLight) => {
            const iconHolder = themeToggleBtn.querySelector(".theme-toggle-icon");
            if (iconHolder) {
                iconHolder.innerHTML = isLight ? sunSvg : moonSvg;
            }
            themeToggleBtn.setAttribute("aria-label", isLight ? "Karanlik tema" : "Aydinlik tema");
        };

        const isInitiallyLight = document.documentElement.classList.contains("light-theme")
            || document.body.classList.contains("light-theme");
        updateIcon(isInitiallyLight);

        themeToggleBtn.addEventListener("click", () => {
            const isLight = document.body.classList.toggle("light-theme");
            document.documentElement.classList.toggle("light-theme", isLight);
            localStorage.setItem("theme", isLight ? "light" : "dark");
            updateIcon(isLight);
        });
    }

    // 4. Mobile Navigation Drawer
    const mobileMenuBtn = document.getElementById("mobile-menu-btn");
    const mobileDrawer = document.getElementById("mobile-nav-drawer");
    if (mobileMenuBtn && mobileDrawer) {
        mobileMenuBtn.addEventListener("click", () => {
            const isOpen = mobileDrawer.classList.toggle("open");
            mobileMenuBtn.setAttribute("aria-expanded", isOpen ? "true" : "false");
        });
        mobileDrawer.querySelectorAll("a").forEach(link => {
            link.addEventListener("click", () => {
                mobileDrawer.classList.remove("open");
                mobileMenuBtn.setAttribute("aria-expanded", "false");
            });
        });
    }

    // 5. Portfolio Category Filtering
    const filterTabs = document.querySelectorAll(".filter-tab");
    const portfolioCards = document.querySelectorAll(".portfolio-card");

    if (filterTabs.length > 0 && portfolioCards.length > 0) {
        filterTabs.forEach(tab => {
            tab.addEventListener("click", () => {
                filterTabs.forEach(t => t.classList.remove("active"));
                tab.classList.add("active");

                const filterValue = tab.getAttribute("data-filter");
                portfolioCards.forEach(card => {
                    const cardCat = card.getAttribute("data-category");
                    if (filterValue === "all" || cardCat === filterValue) {
                        card.classList.remove("hide");
                    } else {
                        card.classList.add("hide");
                    }
                });
            });
        });
    }

    // 6. Copy Email Helper
    const copyEmailBtn = document.getElementById("copy-email-btn");
    if (copyEmailBtn) {
        copyEmailBtn.addEventListener("click", async () => {
            const email = copyEmailBtn.getAttribute("data-email") || "";
            if (!email) return;
            try {
                await navigator.clipboard.writeText(email);
                const original = copyEmailBtn.innerHTML;
                copyEmailBtn.innerHTML = '<svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
                copyEmailBtn.style.color = "var(--success)";
                setTimeout(() => {
                    copyEmailBtn.innerHTML = original;
                    copyEmailBtn.style.color = "";
                }, 1800);
            } catch {
                // Clipboard unavailable
            }
        });
    }

    // Trigger animations on load & scroll
    animateSkills();
    handleNavbarScroll();
    window.addEventListener("scroll", () => {
        animateSkills();
        handleNavbarScroll();
    }, { passive: true });

    // 7. Contact Form Submission with Rate-Limit Countdown
    const contactForm = document.getElementById("contact-form");
    if (contactForm) {
        const submitBtn = document.getElementById("contact-submit");
        if (submitBtn) {
            submitBtn.setAttribute("data-original-text", submitBtn.textContent.trim());
        }

        contactForm.addEventListener("submit", async (e) => {
            e.preventDefault();
            const statusDiv = document.getElementById("contact-status");
            if (!submitBtn || !statusDiv) return;

            submitBtn.disabled = true;
            submitBtn.textContent = "Gönderiliyor... / Sending...";
            statusDiv.style.display = "none";
            statusDiv.classList.remove("is-success", "is-error");

            const formData = new FormData(contactForm);
            let countdownSeconds = 0;

            try {
                const response = await fetch("api/contact.php", {
                    method: "POST",
                    body: formData
                });
                const result = await response.json();

                statusDiv.style.display = "block";
                statusDiv.textContent = result.message;

                if (result.success) {
                    statusDiv.classList.add("is-success");
                    contactForm.reset();
                    countdownSeconds = 60;
                } else {
                    statusDiv.classList.add("is-error");
                    if (result.retry_after && result.retry_after > 0) {
                        countdownSeconds = parseInt(result.retry_after, 10);
                    }
                }
            } catch {
                statusDiv.style.display = "block";
                statusDiv.classList.add("is-error");
                statusDiv.textContent = "Bir hata oluştu. Lütfen tekrar deneyin. / An error occurred. Please try again.";
            } finally {
                const originalText = submitBtn.getAttribute("data-original-text") || "Gönder";
                if (countdownSeconds > 0) {
                    submitBtn.disabled = true;
                    let remaining = countdownSeconds;

                    if (window._contactCooldownInterval) {
                        clearInterval(window._contactCooldownInterval);
                    }

                    const updateCountdown = () => {
                        if (remaining > 0) {
                            submitBtn.textContent = `Bekleyin (${remaining}s) / Wait (${remaining}s)`;
                            remaining--;
                        } else {
                            clearInterval(window._contactCooldownInterval);
                            window._contactCooldownInterval = null;
                            submitBtn.disabled = false;
                            submitBtn.textContent = originalText;
                        }
                    };

                    updateCountdown();
                    window._contactCooldownInterval = setInterval(updateCountdown, 1000);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            }
        });
    }

    // 8. Smooth Internal Page Transitions
    document.querySelectorAll("a").forEach(link => {
        const href = link.getAttribute("href");
        const target = link.getAttribute("target");
        const download = link.hasAttribute("download");

        if (
            !href ||
            href.startsWith("#") ||
            href.startsWith("javascript:") ||
            target === "_blank" ||
            download ||
            href.includes("mailto:") ||
            href.includes("tel:")
        ) {
            return;
        }

        const isInternal = href.startsWith("/") ||
            href.startsWith("./") ||
            href.startsWith("../") ||
            !href.includes("://") ||
            href.startsWith(window.location.origin);

        if (isInternal) {
            link.addEventListener("click", (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.which === 2) {
                    return;
                }
                e.preventDefault();
                document.body.classList.add("page-fade-out");
                setTimeout(() => {
                    window.location.href = href;
                }, 180);
            });
        }
    });

    window.addEventListener("pageshow", (e) => {
        if (e.persisted) {
            document.body.classList.remove("page-fade-out");
        }
    });
});
