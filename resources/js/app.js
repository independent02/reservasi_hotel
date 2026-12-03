import Alpine from "alpinejs";

window.Alpine = Alpine;

const dismissibleAlertTimers = new WeakMap();
const feedbackModalAutoTimers = new WeakMap();
const feedbackModalCloseTimers = new WeakMap();
let midtransSnapPromise;

const loadMidtransSnap = (url, clientKey) => {
  if (typeof window.snap?.pay === "function") return Promise.resolve();
  if (midtransSnapPromise) return midtransSnapPromise;
  if (!url || !clientKey) {
    const error = new Error("Midtrans Snap URL or client key is missing.");
    error.name = "MidtransSnapLoadError";
    return Promise.reject(error);
  }

  const script = document.createElement("script");
  script.id = "midtrans-snap-js";
  script.src = url;
  script.async = true;
  script.dataset.clientKey = clientKey;
  midtransSnapPromise = new Promise((resolve, reject) => {
    script.addEventListener("load", () => {
      if (typeof window.snap?.pay === "function") {
        resolve();
        return;
      }

      const error = new Error("Midtrans Snap loaded without exposing its payment API.");
      error.name = "MidtransSnapLoadError";
      reject(error);
    }, { once: true });
    script.addEventListener("error", () => {
      const error = new Error("Midtrans Snap could not be loaded.");
      error.name = "MidtransSnapLoadError";
      reject(error);
    }, { once: true });
    document.head.append(script);
  }).catch((error) => {
    script.remove();
    midtransSnapPromise = undefined;
    throw error;
  });

  return midtransSnapPromise;
};

const clearFeedbackModalTimers = (modal) => {
  const autoTimer = feedbackModalAutoTimers.get(modal);
  if (autoTimer !== undefined) {
    window.clearTimeout(autoTimer);
    feedbackModalAutoTimers.delete(modal);
  }

  const closeTimer = feedbackModalCloseTimers.get(modal);
  if (closeTimer !== undefined) {
    window.clearTimeout(closeTimer);
    feedbackModalCloseTimers.delete(modal);
  }
};

const scheduleFeedbackAutoDismiss = (modal) => {
  const existingTimer = feedbackModalAutoTimers.get(modal);
  if (existingTimer !== undefined) {
    window.clearTimeout(existingTimer);
    feedbackModalAutoTimers.delete(modal);
  }

  const delay = Number(modal.dataset.autoDismiss);
  if (!Number.isFinite(delay) || delay <= 0) return;

  const timer = window.setTimeout(() => {
    feedbackModalAutoTimers.delete(modal);
    closeFeedbackModal(modal);
  }, delay);
  feedbackModalAutoTimers.set(modal, timer);
};

const syncFeedbackModalScrollLock = () => {
  const hasOpenModal = document.querySelector("[data-feedback-modal].is-visible:not([hidden])");
  document.body.classList.toggle("has-feedback-modal", Boolean(hasOpenModal));
};

const pageContent = document.querySelector("[data-page-content]");
const pageSkeleton = document.querySelector("[data-page-skeleton]");
let pageSkeletonTimer;
let navigationProgressHideTimer;

const skeletonVariantForUrl = (url) => {
  if (url.pathname.startsWith("/admin")) return "admin";
  if (url.pathname.startsWith("/profile")) return "profile";
  if (url.pathname.startsWith("/my-reservations")) return "reservations";
  if (url.pathname.startsWith("/reservations/") || url.pathname.startsWith("/rooms/")) return "detail";
  return "home";
};

const navigationProgressBar = () => {
  let progress = document.querySelector("[data-navigation-progress]");
  if (progress) return progress;

  progress = document.createElement("div");
  progress.className = "navigation-progress";
  progress.setAttribute("data-navigation-progress", "");
  progress.setAttribute("aria-hidden", "true");
  progress.append(document.createElement("span"));
  document.body.append(progress);

  return progress;
};

const startNavigationProgress = () => {
  window.clearTimeout(navigationProgressHideTimer);
  const progress = navigationProgressBar();
  progress.classList.remove("is-complete", "is-started");
  progress.classList.add("is-active");
  window.requestAnimationFrame(() => {
    window.requestAnimationFrame(() => progress.classList.add("is-started"));
  });
};

const finishNavigationProgress = () => {
  const progress = document.querySelector("[data-navigation-progress]");
  if (!progress) return;

  progress.classList.remove("is-started");
  progress.classList.add("is-complete");
  window.clearTimeout(navigationProgressHideTimer);
  navigationProgressHideTimer = window.setTimeout(() => {
    progress.classList.remove("is-active", "is-complete");
  }, 220);
};

const showPageSkeleton = (url) => {
  if (!pageContent || !pageSkeleton) return;

  startNavigationProgress();
  window.clearTimeout(pageSkeletonTimer);
  pageSkeletonTimer = window.setTimeout(() => {
    pageSkeleton.dataset.skeletonVariant = skeletonVariantForUrl(url);
    const topbar = document.querySelector("[data-navbar], .flow-topbar, .auth-account-topbar, .payments-topbar");
    const top = topbar ? Math.max(0, topbar.getBoundingClientRect().bottom) : 0;
    pageSkeleton.style.setProperty("--page-skeleton-top", `${top}px`);
    pageSkeleton.style.setProperty("--page-skeleton-document-top", `${top + window.scrollY}px`);
    pageSkeleton.hidden = false;
    pageSkeleton.setAttribute("aria-hidden", "false");
    pageContent.classList.remove("is-page-ready");
    pageContent.classList.add("is-page-loading");
  }, 120);
};

const restorePageContent = () => {
  window.clearTimeout(pageSkeletonTimer);
  if (pageSkeleton) {
    pageSkeleton.hidden = true;
    pageSkeleton.setAttribute("aria-hidden", "true");
  }
  finishNavigationProgress();
  if (!pageContent) return;

  pageContent.classList.remove("is-page-loading", "is-page-ready");
  window.requestAnimationFrame(() => pageContent.classList.add("is-page-ready"));
};

const isDifferentInternalPage = (url) => (
  url.origin === window.location.origin
  && (url.pathname !== window.location.pathname || url.search !== window.location.search)
);

document.addEventListener("click", (event) => {
  if (!(event.target instanceof Element)
    || event.defaultPrevented
    || event.button !== 0
    || event.metaKey
    || event.ctrlKey
    || event.shiftKey
    || event.altKey) return;

  const link = event.target.closest("a[href]");
  if (!link
    || link.hasAttribute("download")
    || link.target === "_blank"
    || link.relList.contains("external")
    || link.hasAttribute("data-skip-page-loader")) return;

  try {
    const url = new URL(link.href, window.location.href);
    if (isDifferentInternalPage(url)) showPageSkeleton(url);
  } catch (error) {
    console.error("Could not prepare page navigation skeleton.", error);
  }
});

document.addEventListener("submit", (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement)
    || event.defaultPrevented
    || form.target === "_blank"
    || form.hasAttribute("data-skip-page-loader")) return;

  try {
    const url = new URL(form.action || window.location.href, window.location.href);
    if (url.origin === window.location.origin) showPageSkeleton(url);
  } catch (error) {
    console.error("Could not prepare form navigation skeleton.", error);
  }
});

window.addEventListener("pageshow", restorePageContent);

const showFeedbackModal = (modal) => {
  clearFeedbackModalTimers(modal);

  const wasHidden = modal.hidden;
  modal.hidden = false;
  modal.setAttribute("aria-hidden", "false");
  modal.classList.remove("is-closing");
  if (wasHidden) {
    modal.classList.remove("is-visible");
    window.requestAnimationFrame(() => {
      modal.classList.add("is-visible");
      scheduleFeedbackAutoDismiss(modal);
    });
  } else {
    modal.classList.add("is-visible");
    scheduleFeedbackAutoDismiss(modal);
  }
  document.body.classList.add("has-feedback-modal");
  modal.querySelector("[data-feedback-close]")?.focus({ preventScroll: true });
};

const closeFeedbackModal = (modal) => {
  if (modal.hidden || modal.classList.contains("is-closing")) return;

  const autoTimer = feedbackModalAutoTimers.get(modal);
  if (autoTimer !== undefined) {
    window.clearTimeout(autoTimer);
    feedbackModalAutoTimers.delete(modal);
  }

  const reloadOnClose = modal.hasAttribute("data-reload-on-close");
  modal.classList.remove("is-visible");
  modal.classList.add("is-closing");
  modal.setAttribute("aria-hidden", "true");

  const delay = window.matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : 300;
  const timer = window.setTimeout(() => {
    if (modal.hasAttribute("data-keep-feedback")) {
      modal.hidden = true;
      modal.classList.remove("is-closing");
    } else {
      modal.remove();
    }
    feedbackModalCloseTimers.delete(modal);
    syncFeedbackModalScrollLock();
    if (reloadOnClose) window.location.reload();
  }, delay);
  feedbackModalCloseTimers.set(modal, timer);
};

document.querySelectorAll("[data-feedback-modal].is-visible:not([hidden])").forEach((modal) => {
  document.body.classList.add("has-feedback-modal");
  scheduleFeedbackAutoDismiss(modal);
});

document.addEventListener("click", (event) => {
  if (!(event.target instanceof Element)) return;

  const modal = event.target.closest("[data-feedback-modal]");
  if (modal && (event.target.closest("[data-feedback-close]") || event.target.matches("[data-feedback-backdrop]"))) {
    closeFeedbackModal(modal);
    return;
  }

  const closeButton = event.target.closest("[data-dismiss-alert]");
  const alert = closeButton?.closest("[data-dismissible-alert]");
  if (!alert || alert.hidden || alert.classList.contains("is-closing")) return;

  alert.classList.add("is-closing");
  const delay = window.matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : 180;
  const timer = window.setTimeout(() => {
    if (alert.hasAttribute("data-keep-alert")) {
      alert.hidden = true;
      alert.classList.remove("is-closing");
    } else {
      alert.remove();
    }
    dismissibleAlertTimers.delete(alert);
  }, delay);
  dismissibleAlertTimers.set(alert, timer);
});

document.addEventListener("keydown", (event) => {
  if (event.key !== "Escape") return;
  const openModals = document.querySelectorAll("[data-feedback-modal].is-visible:not([hidden])");
  const modal = openModals[openModals.length - 1];
  if (modal) closeFeedbackModal(modal);
});

syncFeedbackModalScrollLock();

Alpine.data("reviewModal", (reservationId) => ({
  reservationId,
  open: false,
  rating: 0,
  ratingLabels: ["Pilih rating", "Sangat buruk", "Kurang", "Cukup", "Baik", "Sangat baik"],
  availableTags: ["Bersih", "Nyaman", "Staf ramah", "Lokasi strategis", "Sarapan enak", "Sebanding harga"],
  tags: [],
  aspectRatings: { cleanliness: 0, comfort: 0, location: 0, service: 0 },
  comment: "",
  photos: [],
  videos: [],
  error: "",

  toggleTag(tag) {
    this.tags = this.tags.includes(tag)
      ? this.tags.filter((selected) => selected !== tag)
      : [...this.tags, tag];
  },

  setFiles(kind, fileList) {
    const maxFiles = kind === "photos" ? 5 : 1;
    const otherCount = kind === "photos" ? this.videos.length : this.photos.length;
    const files = [...fileList];
    if (files.length > maxFiles || files.length + otherCount > 6) {
      this.error = "Unggah maksimal 5 foto dan 1 video (total 6 file).";
    } else {
      this.error = "";
    }

    const accepted = files.slice(0, Math.min(maxFiles, 6 - otherCount));
    const input = this.$refs[kind === "photos" ? "photoInput" : "videoInput"];
    const transfer = new DataTransfer();
    accepted.forEach((file) => transfer.items.add(file));
    input.files = transfer.files;
    this[kind] = accepted.map((file) => ({
      file,
      name: file.name,
      key: `${file.name}-${file.lastModified}-${crypto.randomUUID()}`,
    }));
  },

  addDroppedFiles(fileList) {
    const dropped = [...fileList];
    for (const [kind, predicate] of [
      ["photos", (file) => file.type.startsWith("image/")],
      ["videos", (file) => file.type.startsWith("video/")],
    ]) {
      const additions = dropped.filter(predicate);
      if (!additions.length) continue;
      const input = this.$refs[kind === "photos" ? "photoInput" : "videoInput"];
      const transfer = new DataTransfer();
      [...this[kind].map((item) => item.file), ...additions].forEach((file) => transfer.items.add(file));
      this.setFiles(kind, transfer.files);
    }
  },

  removeFile(kind, index) {
    this[kind].splice(index, 1);
    const input = this.$refs[kind === "photos" ? "photoInput" : "videoInput"];
    const transfer = new DataTransfer();
    this[kind].forEach((item) => transfer.items.add(item.file));
    input.files = transfer.files;
    this.error = "";
  },
}));

Alpine.start();

const menuButton = document.querySelector("[data-menu-toggle]");
const navigation = document.querySelector("[data-navigation]");
const menuCloseButton = navigation?.querySelector("[data-menu-close]");
const menuBackdrop = document.querySelector("[data-menu-backdrop]");
const landingHeader = document.querySelector(".landing-header");

if (landingHeader) {
  const updateHeaderOnScroll = () => {
    landingHeader.classList.toggle("is-scrolled", window.scrollY > 24);
  };

  updateHeaderOnScroll();
  window.addEventListener("scroll", updateHeaderOnScroll, { passive: true });
}

const themeToggles = document.querySelectorAll("[data-theme-toggle]");
const updateThemeButtons = () => {
  const isDark = document.documentElement.classList.contains("dark");
  const locale = document.documentElement.lang;
  themeToggles.forEach((button) => {
    button.setAttribute("aria-pressed", String(isDark));
    button.setAttribute(
      "aria-label",
      locale === "en"
        ? isDark ? "Switch to light mode" : "Switch to dark mode"
        : isDark ? "Aktifkan mode terang" : "Aktifkan mode gelap",
    );
    const label = button.querySelector("[data-theme-label]");
    if (label) {
      label.textContent = locale === "en"
        ? isDark ? "Light" : "Dark"
        : isDark ? "Terang" : "Gelap";
    }
  });
};

themeToggles.forEach((button) => {
  button.addEventListener("click", () => {
    const isDark = document.documentElement.classList.toggle("dark");
    try {
      localStorage.setItem("stayvia-theme", isDark ? "dark" : "light");
    } catch (error) {
      console.error("Preferensi tema tidak dapat disimpan.", error);
    }
    updateThemeButtons();
  });
});
updateThemeButtons();

if (navigation) {
  const sectionLinks = [...navigation.querySelectorAll('a[href^="#"]')];
  const sectionLinksById = new Map(
    sectionLinks.map((link) => [link.hash.slice(1), link]),
  );
  const observedSections = [...sectionLinksById.keys()]
    .map((id) => document.getElementById(id))
    .filter(Boolean);
  const results = document.querySelector("#hasil");
  let pendingSectionId = null;

  const setCurrentLink = (id) => {
    const link = sectionLinksById.get(id);

    sectionLinks.forEach((sectionLink) => {
      const isCurrent = sectionLink === link;
      sectionLink.classList.toggle("is-current", isCurrent);
      if (isCurrent) {
        sectionLink.setAttribute("aria-current", "location");
      } else {
        sectionLink.removeAttribute("aria-current");
      }
    });
  };

  sectionLinks.forEach((link) => {
    link.addEventListener("click", () => {
      pendingSectionId = link.hash.slice(1);
      setCurrentLink(pendingSectionId);
    });
  });

  if (results) {
    observedSections.push(results);
  }

  if ("IntersectionObserver" in window) {
    const observer = new IntersectionObserver(
      (entries) => {
        const activeEntries = entries.filter((entry) => entry.isIntersecting);
        if (!activeEntries.length) {
          return;
        }

        const pendingEntry = activeEntries.find(
          (entry) => entry.target.id === pendingSectionId,
        );
        if (pendingEntry) {
          pendingSectionId = null;
          setCurrentLink(pendingEntry.target.id);
          return;
        }

        if (pendingSectionId) {
          return;
        }

        const currentEntry = activeEntries.sort(
          (first, second) =>
            Math.abs(first.boundingClientRect.top) -
            Math.abs(second.boundingClientRect.top),
        )[0];
        setCurrentLink(currentEntry.target.id === "hasil" ? "koleksi" : currentEntry.target.id);
      },
      { rootMargin: "-80px 0px -65% 0px", threshold: 0 },
    );

    observedSections.forEach((section) => observer.observe(section));
  }

  const initialSectionId = window.location.hash.slice(1);
  if (sectionLinksById.has(initialSectionId)) {
    setCurrentLink(initialSectionId);
  }
}

if (menuButton && navigation) {
  let menuClosingTimer;

  const setNavigationOpen = (isOpen, restoreFocus = false) => {
    navigation.classList.toggle("open", isOpen);
    window.clearTimeout(menuClosingTimer);
    if (isOpen) {
      landingHeader?.classList.remove("menu-closing");
      landingHeader?.classList.add("menu-open");
    } else {
      landingHeader?.classList.remove("menu-open");
      if (landingHeader) {
        landingHeader.classList.add("menu-closing");
        const closeDelay = window.matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : 240;
        menuClosingTimer = window.setTimeout(() => {
          landingHeader.classList.remove("menu-closing");
        }, closeDelay);
      }
    }
    menuButton.setAttribute("aria-expanded", String(isOpen));
    menuButton.setAttribute("aria-label", isOpen ? menuButton.dataset.menuCloseLabel : menuButton.dataset.menuOpenLabel);
    menuBackdrop?.classList.toggle("is-visible", isOpen);
    menuBackdrop?.setAttribute("aria-hidden", String(!isOpen));
    if (menuBackdrop) menuBackdrop.tabIndex = isOpen ? 0 : -1;
    document.body.classList.toggle("has-mobile-navigation", isOpen);

    if (isOpen) {
      window.requestAnimationFrame(() => {
        (menuCloseButton || navigation.querySelector("a[href]"))?.focus({ preventScroll: true });
      });
    } else if (restoreFocus) {
      menuButton.focus({ preventScroll: true });
    }
  };

  menuButton.addEventListener("click", () => {
    const isOpen = menuButton.getAttribute("aria-expanded") === "true";
    setNavigationOpen(!isOpen);
  });

  menuCloseButton?.addEventListener("click", () => setNavigationOpen(false, true));

  navigation.querySelectorAll("a").forEach((link) => {
    link.addEventListener("click", () => {
      setNavigationOpen(false);
    });
  });

  menuBackdrop?.addEventListener("click", () => setNavigationOpen(false, true));

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && menuButton.getAttribute("aria-expanded") === "true") {
      setNavigationOpen(false, true);
    }
  });

  window.matchMedia("(min-width: 901px)").addEventListener("change", (event) => {
    if (event.matches && menuButton.getAttribute("aria-expanded") === "true") {
      setNavigationOpen(false);
    }
  });
}

const profileDropdown = document.querySelector("[data-profile-dropdown]");
const profileToggle = profileDropdown?.querySelector("[data-profile-toggle]");
const profileMenu = profileDropdown?.querySelector("[data-profile-menu]");

if (profileDropdown && profileToggle && profileMenu) {
  const closeProfileMenu = (restoreFocus = false) => {
    profileMenu.hidden = true;
    profileToggle.setAttribute("aria-expanded", "false");
    if (restoreFocus) profileToggle.focus();
  };

  profileToggle.addEventListener("click", () => {
    const isOpen = profileToggle.getAttribute("aria-expanded") === "true";
    profileMenu.hidden = isOpen;
    profileToggle.setAttribute("aria-expanded", String(!isOpen));
  });

  profileMenu.querySelectorAll("a, button").forEach((item) => {
    item.addEventListener("click", () => closeProfileMenu());
  });

  document.addEventListener("click", (event) => {
    if (event.target instanceof Node && !profileDropdown.contains(event.target)) {
      closeProfileMenu();
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && profileToggle.getAttribute("aria-expanded") === "true") {
      closeProfileMenu(true);
    }
  });
}

const addDaysToDate = (value, days) => {
  if (!value) return "";
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return "";
  date.setUTCDate(date.getUTCDate() + days);
  return date.toISOString().slice(0, 10);
};

const nightsBetween = (checkin, checkout) => {
  if (!checkin || !checkout) return 1;
  const start = Date.parse(`${checkin}T00:00:00Z`);
  const end = Date.parse(`${checkout}T00:00:00Z`);
  if (!Number.isFinite(start) || !Number.isFinite(end)) return 1;
  return Math.max(1, Math.round((end - start) / 86400000));
};

const searchDestination = document.querySelector("[data-search-destination]");

document.querySelectorAll("[data-back-to-top]").forEach((button) => {
  button.addEventListener("click", () => {
    window.scrollTo({ top: 0, behavior: "smooth" });
  });
});

if (searchDestination) {
  const searchForm = searchDestination.form;

  searchDestination.addEventListener("keyup", (event) => {
    if (event.key === "Enter") {
      searchForm.requestSubmit();
    }
  });
}

const hotelSearchForm = document.querySelector("[data-hotel-search-form]");

if (hotelSearchForm) {
  const checkin = hotelSearchForm.querySelector("[data-search-checkin]");
  const checkout = hotelSearchForm.querySelector("[data-search-checkout]");

  const updateCheckoutMinimum = () => {
    const minimum = addDaysToDate(checkin.value, 1);
    if (!minimum) return;
    checkout.min = minimum;
    if (checkout.value && checkout.value < minimum) checkout.value = minimum;
  };

  updateCheckoutMinimum();
  checkin.addEventListener("change", updateCheckoutMinimum);
}

document.querySelectorAll("[data-favorite]").forEach((button) => {
  button.addEventListener("click", () => {
    const isFavorite = button.getAttribute("aria-pressed") !== "true";
    button.setAttribute("aria-pressed", String(isFavorite));
  });
});

if (document.querySelector("#hasil") && (!window.location.hash || window.location.hash === "#hasil")) {
  document.querySelector("#hasil").scrollIntoView({ behavior: "smooth" });
}

const selection = document.querySelector("[data-room-selector]");

if (selection) {
  const form = selection.querySelector("[data-room-form]");
  const rooms = [...selection.querySelectorAll("[data-room-option]")];
  const selectedInputs = selection.querySelector("[data-selected-inputs]");
  const feedback = selection.querySelector("[data-selection-feedback]");
  const submitButton = selection.querySelector("[data-selection-submit]");
  const countdown = selection.querySelector("[data-selection-countdown]");
  const countdownTime = countdown.querySelector("[data-countdown-time]");
  const countdownLabel = countdown.querySelector("[data-countdown-label]");
  const progress = countdown.querySelector("[data-countdown-progress]");
  const roomCount = Number(selection.dataset.roomCount);
  const price = Number(selection.dataset.roomPrice);
  let nights = Number(selection.dataset.nights);
  const token = document.querySelector('meta[name="csrf-token"]').content;
  let selected = JSON.parse(selection.dataset.initialRooms);
  let expiry = selection.dataset.selectionExpiry || null;
  let confirmedSelection = [...selected];
  let confirmedExpiry = expiry;
  let requestPending = false;
  let selectionVersion = 0;
  let selectionSyncPromise = null;
  let submitWaitPromise = null;
  let allowSubmitAfterLock = false;
  let expired = false;
  let expiryNotified = false;
  let stayCriteriaDirty = false;

  const updateSummary = () => {
    const selectedRooms = rooms.filter((room) => selected.includes(Number(room.dataset.number)));
    const floorLabels = [...new Set(selectedRooms.map((room) => room.dataset.floor))].sort();
    selectedInputs.replaceChildren(...selected.map((number) => {
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = "room_numbers[]";
      input.value = String(number);
      return input;
    }));
    selection.querySelector("[data-summary-rooms]").textContent =
      selectedRooms.length ? selectedRooms.map((room) => room.dataset.label).join(", ") : "-";
    selection.querySelector("[data-summary-floor]").textContent =
      floorLabels.length ? floorLabels.join(", ") : "-";
    selection.querySelector("[data-summary-total]").textContent =
      `Rp${new Intl.NumberFormat("id-ID").format(price * nights * selectedRooms.length)}`;
    const nightsSummary = selection.querySelector("[data-summary-nights]");
    nightsSummary.textContent = nightsSummary.dataset.nightsTemplate.replace("__COUNT__", String(nights));
    submitButton.disabled = selectedRooms.length !== roomCount || expired || stayCriteriaDirty;
  };

  const renderRooms = () => {
    for (const room of rooms) {
      const number = Number(room.dataset.number);
      const isSelected = selected.includes(number);
      const status = isSelected ? "selected" : room.dataset.baseStatus;
      room.classList.remove("is-selected", "is-available");
      room.classList.add(`is-${status}`);
      room.dataset.status = status;
      room.setAttribute("aria-pressed", String(isSelected));
      room.disabled = expired || stayCriteriaDirty || (!isSelected && ["occupied", "locked"].includes(status));
      const statusLabels = {
        available: "tersedia",
        selected: "dipilih",
        occupied: "terisi",
        locked: "dikunci sementara",
      };
      room.setAttribute("aria-label", `Kamar ${room.dataset.label}, ${statusLabels[status]}`);
      let stateIndicator = room.querySelector(".room-tile-state");
      if (["occupied", "locked"].includes(status)) {
        if (!stateIndicator) {
          stateIndicator = document.createElement("span");
          stateIndicator.className = "room-tile-state";
          stateIndicator.setAttribute("aria-hidden", "true");
          room.append(stateIndicator);
        }
        stateIndicator.textContent = status === "occupied" ? "×" : "⌑";
      } else if (stateIndicator) {
        stateIndicator.remove();
      }
    }
    updateSummary();
  };

  const showMessage = (message, isError = false) => {
    feedback.textContent = message;
    feedback.classList.toggle("is-error", isError);
  };

  const stayDateEditor = selection.querySelector("[data-stay-date-editor]");
  if (stayDateEditor) {
    const stayCheckin = stayDateEditor.querySelector("[data-stay-checkin]");
    const stayCheckout = stayDateEditor.querySelector("[data-stay-checkout]");
    const stayNotice = stayDateEditor.querySelector("[data-stay-date-notice]");
    const stayInputs = [
      stayCheckin,
      stayCheckout,
      stayDateEditor.querySelector("[name='checkin_time']"),
      stayDateEditor.querySelector("[name='checkout_time']"),
    ];

    const updateStayDateSummary = () => {
      const minimum = addDaysToDate(stayCheckin.value, 1);
      if (minimum) {
        stayCheckout.min = minimum;
        if (stayCheckout.value && stayCheckout.value < minimum) stayCheckout.value = minimum;
      }

      nights = nightsBetween(stayCheckin.value, stayCheckout.value);
      stayCriteriaDirty =
        stayCheckin.value !== selection.dataset.checkin ||
        stayCheckout.value !== selection.dataset.checkout ||
        stayInputs[2].value !== selection.dataset.checkinTime ||
        stayInputs[3].value !== selection.dataset.checkoutTime;
      stayNotice.hidden = !stayCriteriaDirty;
      renderRooms();
    };

    stayInputs.forEach((input) => input.addEventListener("change", updateStayDateSummary));
    updateStayDateSummary();
  }

  const updateCountdown = () => {
    if (!expiry) {
      countdownTime.textContent = "";
      progress.style.setProperty("--countdown-progress", "0%");
      return;
    }
    const remaining = Math.max(0, Math.ceil((Date.parse(expiry) - Date.now()) / 1000));
    const minutes = String(Math.floor(remaining / 60)).padStart(2, "0");
    const seconds = String(remaining % 60).padStart(2, "0");
    countdownTime.textContent = `${minutes}:${seconds}`;
    progress.style.setProperty("--countdown-progress", `${Math.min(100, remaining / 600 * 100)}%`);
    countdown.classList.toggle("is-urgent", remaining <= 120);

    if (remaining === 0 && !expiryNotified && !requestPending) {
      expiryNotified = true;
      expired = true;
      selected = [];
      renderRooms();
      countdownLabel.textContent = "Waktu pemilihan habis";
      showMessage("Waktu pemilihan habis. Pilih kamar kembali untuk memulai penguncian baru.", true);
      expiry = null;
      requestPending = true;
      fetch(selection.dataset.lockUrl, {
        method: "POST",
        keepalive: true,
        headers: {
          "Content-Type": "application/json",
          "Accept": "application/json",
          "X-CSRF-TOKEN": token,
        },
        body: JSON.stringify({
          checkin: selection.dataset.checkin,
          checkout: selection.dataset.checkout,
          rooms: roomCount,
          room_numbers: [],
        }),
      }).catch(() => {
        showMessage("Waktu penguncian habis. Muat ulang halaman untuk memperbarui ketersediaan kamar.", true);
      }).finally(() => {
        requestPending = false;
        expired = false;
        renderRooms();
      });
    }
  };

  const syncSelection = () => {
    if (selectionSyncPromise) return selectionSyncPromise;

    selectionSyncPromise = (async () => {
      while (requestPending) {
        const version = selectionVersion;
        const nextSelection = [...selected];

        try {
          const response = await fetch(selection.dataset.lockUrl, {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              "Accept": "application/json",
              "X-CSRF-TOKEN": token,
            },
            body: JSON.stringify({
              checkin: selection.dataset.checkin,
              checkout: selection.dataset.checkout,
              rooms: roomCount,
              room_numbers: nextSelection,
            }),
          });
          const result = await response.json().catch(() => ({}));

          if (!response.ok) {
            throw new Error(
              result.errors?.room_numbers?.[0]
                || result.message
                || "Kamar tidak dapat dikunci. Silakan coba lagi.",
            );
          }

          if (!Array.isArray(result.room_numbers)) {
            throw new Error("Respons penguncian kamar tidak valid. Silakan coba lagi.");
          }

          confirmedSelection = result.room_numbers.map(Number);
          confirmedExpiry = result.expires_at || null;
          if (version !== selectionVersion) continue;

          selected = [...confirmedSelection];
          expiry = confirmedExpiry;
          selection.dataset.selectionExpiry = expiry || "";
          expired = false;
          expiryNotified = false;
          countdownLabel.textContent = selected.length ? "Kamar dikunci sementara" : "Pilih kamar untuk mengunci 10 menit";
          requestPending = false;
          showMessage(selected.length ? "Pilihan tersimpan. Selesaikan pemesanan sebelum waktu habis." : "");
          renderRooms();
          updateCountdown();
        } catch (error) {
          if (version !== selectionVersion) continue;

          selected = [...confirmedSelection];
          expiry = confirmedExpiry;
          selection.dataset.selectionExpiry = expiry || "";
          countdownLabel.textContent = selected.length ? "Kamar dikunci sementara" : "Pilih kamar untuk mengunci 10 menit";
          requestPending = false;
          showMessage(
            error instanceof TypeError
              ? "Koneksi gagal. Pilihan kamar sebelumnya dipulihkan; silakan coba lagi."
              : error.message,
            true,
          );
          renderRooms();
          updateCountdown();
          return false;
        }
      }

      return true;
    })().catch((error) => {
      requestPending = false;
      selected = [...confirmedSelection];
      expiry = confirmedExpiry;
      selection.dataset.selectionExpiry = expiry || "";
      countdownLabel.textContent = selected.length ? "Kamar dikunci sementara" : "Pilih kamar untuk mengunci 10 menit";
      showMessage(error.message || "Kamar tidak dapat dikunci. Silakan coba lagi.", true);
      renderRooms();
      updateCountdown();
      return false;
    }).finally(() => {
      selectionSyncPromise = null;
    });

    return selectionSyncPromise;
  };

  const setSelection = (nextSelection) => {
    selected = [...nextSelection];
    selectionVersion++;
    requestPending = true;
    if (selected.length === roomCount) {
      expiry = new Date(Date.now() + 10 * 60 * 1000).toISOString();
      countdownLabel.textContent = "Kamar dikunci sementara";
    } else if (selected.length === 0) {
      expiry = null;
      countdownLabel.textContent = "Pilih kamar untuk mengunci 10 menit";
    }
    selection.dataset.selectionExpiry = expiry || "";
    expired = false;
    expiryNotified = false;
    showMessage("Menyimpan pilihan kamar…");
    renderRooms();
    updateCountdown();
    void syncSelection();
  };

  for (const room of rooms) {
    room.addEventListener("click", () => {
      const number = Number(room.dataset.number);
      if (expired || stayCriteriaDirty) return;
      if (selected.includes(number)) {
        setSelection(selected.filter((selectedNumber) => selectedNumber !== number));
      } else if (selected.length >= roomCount) {
        if (roomCount === 1) {
          setSelection([number]);
        } else {
          showMessage(`Anda hanya dapat memilih ${roomCount} kamar. Hapus pilihan kamar terlebih dahulu untuk menggantinya.`, true);
        }
      } else {
        setSelection([...selected, number]);
      }
    });
  }

  selection.querySelectorAll("[data-floor-tab]").forEach((tab) => {
    tab.addEventListener("click", () => {
      selection.querySelectorAll("[data-floor-tab]").forEach((item) => {
        const active = item === tab;
        item.classList.toggle("is-active", active);
        item.setAttribute("aria-selected", String(active));
      });
      selection.querySelectorAll("[data-floor-panel]").forEach((panel) => {
        const active = panel.dataset.floorPanel === tab.dataset.floorTab;
        panel.classList.toggle("is-active", active);
        panel.hidden = !active;
      });
    });
  });

  form.addEventListener("submit", (event) => {
    if (allowSubmitAfterLock) {
      allowSubmitAfterLock = false;
      return;
    }

    if (selected.length !== roomCount || expired || stayCriteriaDirty) {
      event.preventDefault();
      showMessage(
        stayCriteriaDirty
          ? "Terapkan tanggal terlebih dahulu agar ketersediaan kamar sesuai."
          : "Pilih jumlah kamar sesuai pesanan sebelum melanjutkan.",
        true,
      );
      return;
    }

    if (!requestPending) return;

    event.preventDefault();
    if (submitWaitPromise) return;

    showMessage("Menunggu konfirmasi kunci kamar untuk melanjutkan…");
    submitWaitPromise = (async () => {
      let lockPromise = selectionSyncPromise;
      while (lockPromise) {
        if (!await lockPromise) return;
        if (!requestPending) break;
        lockPromise = selectionSyncPromise;
      }

      if (requestPending || selected.length !== roomCount || expired || stayCriteriaDirty) return;

      allowSubmitAfterLock = true;
      form.requestSubmit(submitButton);
    })().catch((error) => {
      showMessage(error.message || "Kamar tidak dapat dikunci. Silakan coba lagi.", true);
    }).finally(() => {
      submitWaitPromise = null;
    });
  });

  const countdownTimer = window.setInterval(() => {
    updateCountdown();
    if (expired) window.clearInterval(countdownTimer);
  }, 1000);
  renderRooms();
  updateCountdown();

  const refreshAvailability = async () => {
    if (requestPending) return;

    try {
      const params = new URLSearchParams({
        checkin: selection.dataset.checkin,
        checkout: selection.dataset.checkout,
      });
      const response = await fetch(`${selection.dataset.availabilityUrl}?${params}`, {
        headers: { "Accept": "application/json" },
      });
      if (!response.ok) return;
      const result = await response.json();
      const updatedStates = new Map(result.rooms.map((room) => [Number(room.number), room.status]));
      for (const room of rooms) {
        const status = updatedStates.get(Number(room.dataset.number));
        if (!status) continue;
        room.dataset.baseStatus = status === "selected" ? "available" : status;
        if (selected.includes(Number(room.dataset.number)) && status !== "selected") {
          selected = selected.filter((number) => number !== Number(room.dataset.number));
          showMessage(`Kamar ${room.dataset.label} sudah tidak terkunci. Silakan pilih kamar yang tersedia.`, true);
        }
      }
      if (result.selection_expiry) {
        expiry = result.selection_expiry;
        selection.dataset.selectionExpiry = expiry;
      }
      renderRooms();
    } catch {
      showMessage("Status ketersediaan belum dapat diperbarui. Pilihan Anda tetap tersimpan.", true);
    }
  };
  window.setInterval(refreshAvailability, 15000);
}

document.querySelectorAll("[data-selection-expiry]").forEach((selectionTimer) => {
  const expiry = selectionTimer.dataset.selectionExpiry;
  const time = selectionTimer.querySelector("[data-countdown-time]");
  const progress = selectionTimer.querySelector("[data-countdown-progress]");
  const notice = selectionTimer.querySelector(".guest-lock-notice") || selectionTimer;
  const submit = selectionTimer.querySelector("[data-guest-submit]");
  const expiredNotices = selectionTimer.querySelectorAll("[data-guest-expired]");
  if (!expiry || !time || !progress) return;

  const updateGuestCountdown = () => {
    const remaining = Math.max(0, Math.ceil((Date.parse(expiry) - Date.now()) / 1000));
    time.textContent = `${String(Math.floor(remaining / 60)).padStart(2, "0")}:${String(remaining % 60).padStart(2, "0")}`;
    progress.style.setProperty("--countdown-progress", `${Math.min(100, remaining / 600 * 100)}%`);
    notice.classList.toggle("is-urgent", remaining <= 120);
    if (remaining === 0) {
      if (submit) submit.disabled = true;
      expiredNotices.forEach((notice) => {
        notice.hidden = false;
      });
      window.clearInterval(timer);
    }
  };

  const timer = window.setInterval(updateGuestCountdown, 1000);
  updateGuestCountdown();
});

document.querySelectorAll("[data-copy-payment]").forEach((button) => {
  button.addEventListener("click", async () => {
    const feedback = button.closest(".payment-issued-details, .payment-instructions")
      ?.querySelector("[data-copy-feedback]") || document.querySelector("[data-copy-feedback]");
    try {
      await navigator.clipboard.writeText(button.dataset.copyPayment);
      if (feedback) feedback.textContent = "Nomor pembayaran berhasil disalin.";
    } catch {
      if (feedback) feedback.textContent = "Gagal menyalin. Silakan pilih dan salin nomor secara manual.";
    }
  });
});

document.querySelectorAll("[data-payment-selector]").forEach((form) => {
  const options = [...form.querySelectorAll("[data-payment-method]")];
  const details = form.querySelector("[data-selected-method-details]");
  const label = form.querySelector("[data-selected-method-label]");
  const recipient = form.querySelector("[data-selected-method-recipient]");
  const accountName = form.querySelector("[data-selected-method-account-name]");
  const copyButton = form.querySelector("[data-copy-selected-payment]");
  const recipientContainer = form.querySelector("[data-selected-method-recipient-container]");
  const accountContainer = form.querySelector("[data-selected-method-account-container]");
  const qrContainer = form.querySelector("[data-selected-method-qr-container]");
  const qrImage = form.querySelector("[data-selected-method-qr]");
  const senderBankName = form.querySelector("[data-sender-bank-name]");
  let previousMethodIsQris = Boolean(options.find((option) => option.checked)?.dataset.methodQrImage);

  const updateSelectedMethod = () => {
    const selected = options.find((option) => option.checked && !option.disabled);
    form.querySelectorAll(".payment-method-option").forEach((option) => {
      option.classList.toggle("is-selected", option.querySelector("[data-payment-method]") === selected);
    });

    if (!selected) {
      if (details) details.hidden = true;
      if (copyButton) copyButton.disabled = true;
      if (recipientContainer) recipientContainer.hidden = true;
      if (accountContainer) accountContainer.hidden = true;
      if (qrContainer) qrContainer.hidden = true;
      return;
    }

    if (details) details.hidden = false;
    if (label) label.textContent = selected.dataset.methodLabel;
    const isQris = Boolean(selected.dataset.methodQrImage);
    if (senderBankName) {
      senderBankName.readOnly = !isQris;
      if (!isQris) senderBankName.value = selected.dataset.methodBankName || selected.dataset.methodLabel || "";
    }
    if (recipient) recipient.textContent = selected.dataset.methodRecipient;
    if (accountName) accountName.textContent = selected.dataset.methodAccountName;
    if (recipientContainer) recipientContainer.hidden = isQris;
    if (accountContainer) accountContainer.hidden = !selected.dataset.methodAccountName;
    if (qrContainer) qrContainer.hidden = !isQris;
    if (qrImage && isQris) qrImage.src = selected.dataset.methodQrImage;
    if (copyButton) {
      copyButton.dataset.copyPayment = selected.dataset.methodRecipient;
      copyButton.disabled = isQris;
    }
  };

  options.forEach((option) => option.addEventListener("change", () => {
    const selected = options.find((item) => item.checked && !item.disabled);
    const selectedIsQris = Boolean(selected?.dataset.methodQrImage);
    if (senderBankName && selectedIsQris && !previousMethodIsQris) {
      senderBankName.value = "";
    }
    previousMethodIsQris = selectedIsQris;
    updateSelectedMethod();
  }));
  updateSelectedMethod();
});

document.querySelectorAll("[data-payment-countdown]").forEach((countdown) => {
  const expiry = Date.parse(countdown.dataset.paymentExpiry);
  const output = countdown.querySelector("[data-payment-countdown-time]");
  if (!Number.isFinite(expiry) || !output) return;

  const update = () => {
    const seconds = Math.max(0, Math.ceil((expiry - Date.now()) / 1000));
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const remainingSeconds = seconds % 60;
    output.textContent = days > 0
      ? `Sisa waktu ${days}h ${String(hours).padStart(2, "0")}j ${String(minutes).padStart(2, "0")}m`
      : `Sisa waktu ${String(hours).padStart(2, "0")}:${String(minutes).padStart(2, "0")}:${String(remainingSeconds).padStart(2, "0")}`;
    countdown.classList.toggle("is-urgent", seconds <= 1800);
  };

  update();
  window.setInterval(update, 1000);
});

document.querySelectorAll("[data-payment-proof-file]").forEach((input) => {
  const dropzone = input.closest(".payment-upload-dropzone");
  const fileName = dropzone?.querySelector("[data-payment-file-name]");
  if (!dropzone || !fileName) return;

  const showFileName = (file) => {
    fileName.textContent = file ? file.name : "Pilih atau jatuhkan file bukti di sini";
    dropzone.classList.toggle("has-file", Boolean(file));
  };

  input.addEventListener("change", () => showFileName(input.files?.[0]));
  ["dragenter", "dragover"].forEach((eventName) => {
    dropzone.addEventListener(eventName, (event) => {
      event.preventDefault();
      dropzone.classList.add("is-dragging");
    });
  });
  ["dragleave", "drop"].forEach((eventName) => {
    dropzone.addEventListener(eventName, (event) => {
      event.preventDefault();
      dropzone.classList.remove("is-dragging");
    });
  });
  dropzone.addEventListener("drop", (event) => {
    const [file] = event.dataTransfer?.files || [];
    if (!file) return;
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
    showFileName(file);
  });
});

document.querySelectorAll("[data-copy-selected-payment]").forEach((button) => {
  button.addEventListener("click", async () => {
    const feedback = document.querySelector("[data-copy-feedback]");
    try {
      await navigator.clipboard.writeText(button.dataset.copyPayment);
      if (feedback) feedback.textContent = "Nomor pembayaran berhasil disalin.";
    } catch {
      if (feedback) feedback.textContent = "Gagal menyalin. Silakan pilih dan salin nomor secara manual.";
    }
  });
});

document.querySelectorAll("[data-snap-checkout]").forEach((checkout) => {
  const feedback = checkout.querySelector("[data-snap-feedback]");
  const messages = checkout.dataset;
  const payButtons = checkout.querySelectorAll("[data-snap-pay]");
  const statusButton = checkout.querySelector("[data-snap-status]");
  const paymentType = checkout.querySelector("[data-midtrans-payment-type]");
  let pendingPaymentStatusSync = null;

  const setButtonsDisabled = (disabled) => {
    payButtons.forEach((item) => {
      item.disabled = disabled;
    });
    if (statusButton) statusButton.disabled = disabled;
  };

  const setFeedback = (message, state) => {
    if (!feedback) return;
    const feedbackMessage = feedback.querySelector("[data-snap-feedback-message]");
    if (!feedbackMessage) return;
    const dismissTimer = dismissibleAlertTimers.get(feedback);
    if (dismissTimer !== undefined) {
      window.clearTimeout(dismissTimer);
      dismissibleAlertTimers.delete(feedback);
    }

    feedbackMessage.textContent = message || "";
    feedback.dataset.alertType = state === "success" ? "success" : state === "error" ? "error" : "info";
    feedback.dataset.autoDismiss = state === "success" ? "2200" : "3200";
    feedback.setAttribute("role", state === "error" ? "alertdialog" : "dialog");
    const title = feedback.querySelector("[data-feedback-title]");
    const titleKey = state === "success"
      ? "messageTitleSuccess"
      : state === "error"
        ? "messageTitleError"
        : "messageTitleInfo";
    if (title && messages[titleKey]) title.textContent = messages[titleKey];
    if (message) {
      showFeedbackModal(feedback);
    } else {
      closeFeedbackModal(feedback);
    }
  };

  const waitForStatusRetry = (delay) => new Promise((resolve) => {
    window.setTimeout(resolve, delay);
  });

  const syncStatus = async (callbackResult = null, showFeedback = true) => {
    let response;
    let data;
    try {
      response = await fetch(checkout.dataset.statusUrl, {
        method: "POST",
        headers: {
          "Accept": "application/json",
          "X-Requested-With": "XMLHttpRequest",
          "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
        },
      });
      data = await response.json().catch(() => ({}));
    } catch (error) {
      console.error("Could not synchronize Midtrans payment status.", error);
      if (showFeedback) setFeedback(messages.messageStatusError, "error");
      return "unavailable";
    }

    if (!response.ok) {
      if (showFeedback) setFeedback(data.message || messages.messageStatusError, "error");
      return "unavailable";
    }

    const method = data.payment_type || callbackResult?.payment_type;
    if (paymentType) {
      if (["cancel", "expire", "deny", "failure"].includes(data.transaction_status)) {
        paymentType.textContent = "—";
      } else if (method) {
        paymentType.textContent = method;
      }
    }

    if (data.payment_status === "paid" || data.reservation_status === "confirmed") {
      setFeedback(messages.messageSuccess, "success");
      window.location.reload();
      return "paid";
    }

    if (data.payment_status === "pending") {
      if (showFeedback) setFeedback(messages.messagePending, "info");
      return "pending";
    }

    if (data.payment_status === "cancelled") {
      if (showFeedback) setFeedback(messages.messageError, "error");
      window.location.reload();
      return "cancelled";
    }

    if (showFeedback) setFeedback(data.message || messages.messageStatusError, "info");
    return "pending";
  };

  const pollStatusAfterSnap = async (callbackResult = null) => {
    let latestStatus = "unavailable";
    for (let attempt = 0; attempt < 5; attempt++) {
      latestStatus = await syncStatus(callbackResult, false);
      if (latestStatus === "paid" || latestStatus === "cancelled") return latestStatus;
      if (attempt < 4) await waitForStatusRetry(1500);
    }

    setFeedback(messages.messageConfirming, "info");
    return latestStatus;
  };

  checkout.querySelectorAll("[data-snap-pay]").forEach((button) => {
    button.addEventListener("click", async () => {
      setButtonsDisabled(true);
      setFeedback(messages.messageLoading, "info");

      try {
        if (pendingPaymentStatusSync) await pendingPaymentStatusSync;
        const [response] = await Promise.all([
          fetch(checkout.dataset.tokenUrl, {
            method: "POST",
            headers: {
              "Accept": "application/json",
              "X-Requested-With": "XMLHttpRequest",
              "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
            },
          }),
          loadMidtransSnap(checkout.dataset.snapJsUrl, checkout.dataset.clientKey),
        ]);
        const data = await response.json().catch(() => ({}));

        if (!response.ok || !data.token) {
          const detail = data.detail ? ` ${data.detail}` : "";
          setFeedback((data.message || messages.messageTokenError) + detail, "error");
          setButtonsDisabled(false);
          return;
        }

        const countdown = checkout.querySelector("[data-payment-countdown]");
        if (countdown && data.expires_at) {
          countdown.dataset.paymentExpiry = data.expires_at;
          const expiryCopy = countdown.querySelector("[data-payment-expiry-copy]");
          if (expiryCopy && data.expires_at_label && messages.messageExpiryTemplate) {
            expiryCopy.textContent = messages.messageExpiryTemplate.replace("__DATE__", data.expires_at_label);
          }
        }

        window.snap.pay(data.token, {
          onSuccess: async (result) => {
            setFeedback(messages.messageConfirming, "info");
            try {
              await pollStatusAfterSnap(result);
            } finally {
              setButtonsDisabled(false);
            }
          },
          onPending: async (result) => {
            if (result?.payment_type && paymentType) paymentType.textContent = result.payment_type;
            setFeedback(messages.messagePending, "info");
            try {
              await pollStatusAfterSnap(result);
            } finally {
              setButtonsDisabled(false);
            }
          },
          onError: (error) => {
            console.error("Midtrans Snap payment failed.", error);
            setFeedback(messages.messageError, "error");
            if (paymentType) paymentType.textContent = "—";
            setButtonsDisabled(false);
            pendingPaymentStatusSync = syncStatus(null, false)
              .catch((statusError) => {
                console.error("Could not refresh payment state after a Snap error.", statusError);
                return false;
              })
              .finally(() => {
                pendingPaymentStatusSync = null;
              });
          },
          onClose: () => {
            setFeedback(messages.messageClose, "error");
            if (paymentType) paymentType.textContent = "—";
            setButtonsDisabled(false);
            pendingPaymentStatusSync = syncStatus(null, false)
              .catch((statusError) => {
                console.error("Could not refresh payment state after Snap closed.", statusError);
                return false;
              })
              .finally(() => {
                pendingPaymentStatusSync = null;
              });
          },
        });
      } catch (error) {
        console.error("Could not initialize Midtrans Snap checkout.", error);
        setFeedback(
          error?.name === "MidtransSnapLoadError" ? messages.messageSnapUnavailable : messages.messageTokenError,
          "error",
        );
        setButtonsDisabled(false);
      }
    });
  });

  statusButton?.addEventListener("click", async () => {
    setButtonsDisabled(true);
    setFeedback(messages.messageStatusLoading, "info");
    try {
      await pollStatusAfterSnap();
    } catch (error) {
      console.error("Could not synchronize Midtrans payment status.", error);
      setFeedback(messages.messageConfirming, "info");
    } finally {
      setButtonsDisabled(false);
    }
  });

  const returnOrderId = new URLSearchParams(window.location.search).get("order_id");
  if (returnOrderId && returnOrderId === checkout.dataset.orderId) {
    const finishUrl = new URL(window.location.href);
    ["order_id", "status_code", "transaction_status", "payment_type"].forEach((key) => {
      finishUrl.searchParams.delete(key);
    });
    window.history.replaceState(
      null,
      "",
      `${finishUrl.pathname}${finishUrl.search}${finishUrl.hash}`,
    );
    setButtonsDisabled(true);
    setFeedback(messages.messageStatusLoading, "info");
    void pollStatusAfterSnap().finally(() => setButtonsDisabled(false));
  }
});

const bookingDeleteDialog = document.querySelector("[data-booking-delete-dialog]");

if (bookingDeleteDialog instanceof HTMLDialogElement) {
  const bookingDeleteForm = bookingDeleteDialog.querySelector("[data-booking-delete-form]");
  const bookingDeleteLabel = bookingDeleteDialog.querySelector("[data-booking-delete-label]");
  const cancelButton = bookingDeleteDialog.querySelector("[data-booking-delete-cancel]");

  document.querySelectorAll("[data-booking-delete-trigger]").forEach((trigger) => {
    trigger.addEventListener("click", () => {
      if (!(bookingDeleteForm instanceof HTMLFormElement) || !bookingDeleteLabel) return;
      bookingDeleteForm.action = trigger.dataset.deleteUrl;
      bookingDeleteLabel.textContent = trigger.dataset.bookingLabel;
      bookingDeleteDialog.showModal();
    });
  });

  cancelButton?.addEventListener("click", () => bookingDeleteDialog.close());
  bookingDeleteDialog.addEventListener("click", (event) => {
    if (event.target === bookingDeleteDialog) bookingDeleteDialog.close();
  });
}

const bookingCancelDialog = document.querySelector("[data-booking-cancel-dialog]");

if (bookingCancelDialog instanceof HTMLDialogElement) {
  const bookingCancelForm = bookingCancelDialog.querySelector("[data-booking-cancel-form]");
  const bookingCancelLabel = bookingCancelDialog.querySelector("[data-booking-cancel-label]");
  const acknowledgement = bookingCancelDialog.querySelector("[data-booking-cancel-ack]");
  const submitButton = bookingCancelDialog.querySelector("[data-booking-cancel-submit]");
  const otherReason = bookingCancelDialog.querySelector("[data-booking-other-reason]");
  const otherReasonInput = bookingCancelDialog.querySelector("[data-booking-other-reason-input]");

  const updateOtherReason = () => {
    if (!(otherReason instanceof HTMLElement) || !(otherReasonInput instanceof HTMLTextAreaElement)) return;
    const isOtherReasonSelected = bookingCancelForm instanceof HTMLFormElement
      && bookingCancelForm.querySelector('input[name="reason"]:checked')?.value === "Alasan lain";
    otherReason.hidden = !isOtherReasonSelected;
    otherReasonInput.disabled = !isOtherReasonSelected;
    otherReasonInput.required = isOtherReasonSelected;
  };

  document.querySelectorAll("[data-booking-cancel-trigger]").forEach((trigger) => {
    trigger.addEventListener("click", () => {
      if (
        !(bookingCancelForm instanceof HTMLFormElement) ||
        !(bookingCancelLabel instanceof HTMLElement) ||
        !(submitButton instanceof HTMLButtonElement)
      ) return;

      bookingCancelForm.reset();
      updateOtherReason();
      submitButton.disabled = true;
      bookingCancelForm.action = trigger.dataset.cancelUrl;
      bookingCancelLabel.textContent = trigger.dataset.bookingLabel || "Reservasi ini";
      bookingCancelDialog.showModal();
    });
  });

  bookingCancelForm?.querySelectorAll('input[name="reason"]').forEach((input) => {
    input.addEventListener("change", updateOtherReason);
  });

  if (acknowledgement instanceof HTMLInputElement && submitButton instanceof HTMLButtonElement) {
    acknowledgement.addEventListener("change", () => {
      submitButton.disabled = !acknowledgement.checked;
    });
  }

  bookingCancelDialog.querySelector("[data-booking-cancel-close]")?.addEventListener("click", () => {
    bookingCancelDialog.close();
  });
  bookingCancelDialog.addEventListener("click", (event) => {
    if (event.target === bookingCancelDialog) bookingCancelDialog.close();
  });
}

document.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
  if (!(toggle instanceof HTMLButtonElement)) return;

  const input = toggle.closest(".customer-login-input-wrap")?.querySelector("input");
  if (!(input instanceof HTMLInputElement)) return;

  toggle.addEventListener("click", () => {
    const isVisible = input.type === "text";
    input.type = isVisible ? "password" : "text";
    toggle.setAttribute("aria-pressed", String(!isVisible));
    toggle.setAttribute("aria-label", isVisible ? "Tampilkan kata sandi" : "Sembunyikan kata sandi");
  });
});
