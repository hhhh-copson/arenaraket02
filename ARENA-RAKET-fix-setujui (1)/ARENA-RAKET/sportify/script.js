const SETTINGS_KEY = "sportify-settings-v1";
const SPORTS = ["Badminton", "Tenis Lapangan", "Tenis Meja", "Padel", "Pickleball"];
const TIMES = Array.from({ length: 13 }, (_, index) => `${String(index + 8).padStart(2, "0")}:00`);
const appScriptBaseUrl = new URL("./", document.currentScript.src);
const arenaBaseUrl = window.ARENA_BASE_URL
  ? new URL(window.ARENA_BASE_URL, document.baseURI)
  : new URL("../", appScriptBaseUrl);
const NAV_ITEMS = [
  ["dashboard", "Dashboard", "grid"],
  ["fields", "Data Lapangan", "court"],
  ["schedule", "Jadwal Lapangan", "calendar"],
  ["reservations", "Reservasi Saya", "ticket"],
  ["history", "Riwayat Penyewaan", "clock"],
  ["payments", "Pembayaran", "wallet"],
  ["approvals", "Persetujuan Reservasi", "check"],
  ["reports", "Laporan", "chart"],
  ["settings", "Pengaturan", "settings"]
];
const ROLE_NAV = {
  ADMIN: NAV_ITEMS,
  MANAGER: NAV_ITEMS.filter(([id]) => id !== "settings")
    .map(([id, label, glyph]) => id === "reservations" ? [id, "Semua Reservasi", glyph] : [id, label, glyph]),
  CUSTOMER: NAV_ITEMS.filter(([id]) => ["dashboard", "fields", "schedule", "reservations", "history", "payments"].includes(id))
};
const ICONS = {
  grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
  court: '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M12 4v16M3 12h18"/><circle cx="12" cy="12" r="2"/>',
  calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
  ticket: '<path d="M4 5h16v4a3 3 0 0 0 0 6v4H4v-4a3 3 0 0 0 0-6V5Z"/><path d="M12 8v2m0 4v2"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  wallet: '<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/><path d="M6 5V3h12"/>',
  check: '<path d="M20 6 9 17l-5-5"/><circle cx="12" cy="12" r="9"/>',
  chart: '<path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 6-7"/>',
  settings: '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1a1.7 1.7 0 0 1-2.4 2.4l-.1-.1a1.7 1.7 0 0 0-2.9 1.2v.2a1.7 1.7 0 0 1-3.4 0v-.2a1.7 1.7 0 0 0-2.9-1.2l-.1.1a1.7 1.7 0 0 1-2.4-2.4l.1-.1a1.7 1.7 0 0 0-1.2-2.9H4a1.7 1.7 0 0 1 0-3.4h.2a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a1.7 1.7 0 0 1 2.4-2.4l.1.1a1.7 1.7 0 0 0 2.9-1.2V2a1.7 1.7 0 0 1 3.4 0v.2a1.7 1.7 0 0 0 2.9 1.2l.1-.1a1.7 1.7 0 0 1 2.4 2.4l-.1.1a1.7 1.7 0 0 0 1.2 2.9h.2a1.7 1.7 0 0 1 0 3.4h-.2a1.7 1.7 0 0 0-1.2 2.9Z"/>'
};
const state = {
  page: "dashboard",
  data: { courts: [], reservations: [] },
  settings: { name: "Pengelola", center: "Arena Raket Sports Center", whatsapp: "" },
  user: null,
  csrfToken: "",
  search: "",
  sportFilter: "Semua olahraga",
  scheduleDate: localDateString(),
  bookingDraft: null,
  chartPeriod: "week"
};
const pageContent = document.getElementById("pageContent");
const modal = document.getElementById("modal");

function localDateString(date = new Date()) {
  const offset = date.getTimezoneOffset();
  return new Date(date.getTime() - offset * 60000).toISOString().slice(0, 10);
}

async function ensureArenaCsrfToken() {
  if (!state.csrfToken) {
    const csrfResponse = await fetch(new URL("arena_auth.php", arenaBaseUrl), {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "csrf" })
    });
    const csrfResult = await csrfResponse.json();
    if (!csrfResponse.ok || !csrfResult.ok || typeof csrfResult.csrfToken !== "string") {
      throw new Error(csrfResult.message || "Sesi login tidak dapat diperiksa.");
    }
    state.csrfToken = csrfResult.csrfToken;
  }
}

async function arenaApi(action, data = {}) {
  await ensureArenaCsrfToken();
  const response = await fetch(new URL("arena_data_api.php", arenaBaseUrl), {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-Token": state.csrfToken
    },
    body: JSON.stringify({ ...data, action })
  });
  let result;
  try {
    result = await response.json();
  } catch (error) {
    throw new Error("Respons server database tidak valid.");
  }
  if (response.status === 401) {
    window.location.replace(new URL("sportify/penyewaan.html", arenaBaseUrl));
    throw new Error("Sesi login berakhir. Silakan masuk kembali.");
  }
  if (!response.ok || !result.ok) {
    throw new Error(result.message || "Permintaan database gagal.");
  }
  return result;
}

async function loadAuthenticatedUser() {
  await ensureArenaCsrfToken();
  const response = await fetch(new URL("arena_auth.php", arenaBaseUrl), {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-Token": state.csrfToken
    },
    body: JSON.stringify({ action: "session" })
  });
  let result;
  try {
    result = await response.json();
  } catch (error) {
    throw new Error("Respons server autentikasi tidak valid.");
  }
  if (response.status === 401) {
    window.location.replace(new URL("sportify/penyewaan.html", arenaBaseUrl));
    throw new Error("Silakan masuk untuk mengakses data aplikasi.");
  }
  if (!response.ok || !result.ok || !result.user || typeof result.user.name !== "string" || !["ADMIN", "MANAGER", "CUSTOMER"].includes(result.user.role)) {
    throw new Error("Profil akun tidak dapat dimuat.");
  }
  if (result.redirect && window.location.pathname.endsWith("/sportify/index.html")) {
    window.location.replace(result.redirect);
  }
  return result.user;
}

async function refreshDatabaseData() {
  const result = await arenaApi("bootstrap");
  if (!result.data || !Array.isArray(result.data.courts) || !Array.isArray(result.data.reservations)) {
    throw new Error("Format data database tidak valid.");
  }
  state.data = result.data;
}

function escapeHtml(value) {
  return String(value ?? "").replace(/[&<>"']/g, character => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  })[character]);
}

function money(value) {
  return new Intl.NumberFormat("id-ID", {
    style: "currency", currency: "IDR", maximumFractionDigits: 0
  }).format(Number(value) || 0);
}

function formatDate(value, options = { day: "numeric", month: "long", year: "numeric" }) {
  if (!value) return "—";
  const date = new Date(`${value}T12:00:00`);
  return Number.isNaN(date.getTime()) ? "—" : new Intl.DateTimeFormat("id-ID", options).format(date);
}

function courtFor(id) {
  return state.data.courts.find(court => court.id === id);
}

function icon(name) {
  return `<svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[name] || ICONS.grid}</svg>`;
}

function toast(message, type = "success") {
  const region = document.getElementById("toastRegion");
  const item = document.createElement("div");
  item.className = `toast${type === "error" ? " error" : ""}`;
  item.textContent = message;
  region.append(item);
  window.setTimeout(() => item.remove(), 3600);
}

function saveSettings() {
  try {
    localStorage.setItem(SETTINGS_KEY, JSON.stringify(state.settings));
  } catch (error) {
    console.error("ARENA RAKET: settings could not be saved to localStorage.", error);
    toast("Pengaturan gagal disimpan di browser.", "error");
  }
}

function normalizeSports(data) {
  const normalizedSport = sport => sport === "Tenis" || sport === "Tennis" ? "Tenis Lapangan" : sport;
  const courts = data.courts
    .map(court => court.sport === "Tenis" || court.sport === "Tennis" ? { ...court, sport: "Tenis Lapangan" } : court)
    .filter(court => SPORTS.includes(court.sport))
    .sort((a, b) => SPORTS.indexOf(a.sport) - SPORTS.indexOf(b.sport));
  const courtIds = new Set(courts.map(court => court.id));
  const reservations = data.reservations.filter(item => courtIds.has(item.courtId));
  const changed = courts.length !== data.courts.length ||
    data.courts.some(court => !SPORTS.includes(normalizedSport(court.sport)));
  return { data: { ...data, courts, reservations }, changed };
}

async function initialize() {
  document.getElementById("currentYear").textContent = new Date().getFullYear();
  try {
    const savedSettings = localStorage.getItem(SETTINGS_KEY);
    if (savedSettings) state.settings = { ...state.settings, ...JSON.parse(savedSettings) };
    state.user = await loadAuthenticatedUser();
    state.settings.name = state.user.name;
    await refreshDatabaseData();
    const normalized = normalizeSports(state.data);
    state.data = normalized.data;
    if (normalized.changed) toast("Sebagian jenis olahraga tidak didukung dan tidak ditampilkan.");
    render();
    bindEvents();
  } catch (error) {
    console.error("ARENA RAKET failed to initialize.", error);
    pageContent.innerHTML = `<div class="panel empty-state"><strong>ARENA RAKET belum dapat dimuat</strong>${escapeHtml(error.message)}<br>Buka melalui localhost, pastikan Apache dan MySQL aktif, lalu masuk kembali.</div>`;
    toast("Gagal memuat data aplikasi.", "error");
  }
}

function pendingCount() {
  return state.data.reservations.filter(item => item.status === "Menunggu").length;
}

function renderNav() {
  const items = ROLE_NAV[state.user?.role] || ROLE_NAV.CUSTOMER;
  document.getElementById("sideNav").innerHTML = items.map(([id, label, glyph]) => `
    <button class="side-link${state.page === id ? " active" : ""}" data-page="${id}"${state.page === id ? ' aria-current="page"' : ""}>
      <span class="nav-icon">${icon(glyph)}</span><span>${label}</span>
      ${id === "approvals" && pendingCount() ? `<span class="nav-count">${pendingCount()}</span>` : ""}
    </button>`).join("");
  document.getElementById("crumbLabel").textContent = items.find(([id]) => id === state.page)?.[1] || "Dashboard";
  document.getElementById("notificationDot").hidden = state.user?.role === "CUSTOMER" || pendingCount() === 0;
  const initials = state.settings.name.split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join("").toUpperCase();
  const roleLabels = { CUSTOMER: "Pelanggan", MANAGER: "Manager", ADMIN: "Administrator" };
  document.querySelectorAll(".avatar").forEach(avatar => { avatar.textContent = initials || "SP"; });
  document.querySelector(".profile-copy strong").textContent = state.settings.name;
  document.querySelector(".profile-copy small").textContent = state.user ? roleLabels[state.user.role] || "Pengguna" : "Administrator";
  document.querySelector(".top-user > span:last-child").textContent = state.settings.name.split(/\s+/)[0] || "Admin";
}

function render() {
  const preservedValues = Array.from(pageContent.querySelectorAll("input[id], select[id], textarea[id]"))
    .map(element => [element.id, element.value]);
  const visibleItems = ROLE_NAV[state.user?.role] || ROLE_NAV.CUSTOMER;
  if (!visibleItems.some(([id]) => id === state.page)) state.page = "dashboard";
  renderNav();
  const renderers = {
    dashboard: renderDashboard,
    fields: renderFields,
    schedule: renderSchedule,
    reservations: renderReservations,
    history: renderHistory,
    payments: renderPayments,
    approvals: renderApprovals,
    reports: renderReports,
    settings: renderSettings
  };
  pageContent.innerHTML = (renderers[state.page] || renderDashboard)();
  for (const [id, value] of preservedValues) {
    const element = document.getElementById(id);
    if (element && Array.from(element.options || []).some(option => option.value === value) || element && !element.options) {
      element.value = value;
    }
  }
  if (state.page === "reservations") updateBookingSummary();
  closeSidebar();
}

function pageHeading(title, subtitle, action = "") {
  return `<div class="page-heading"><div><p class="eyebrow">${escapeHtml(state.settings.center)} / ARENA RAKET</p><h1>${title}</h1><p>${subtitle}</p></div>${action ? `<div class="heading-actions">${action}</div>` : ""}</div>`;
}

function primaryAction(label, action, iconText = "+") {
  return `<button class="primary-button" data-action="${action}"><span>${iconText}</span>${label}</button>`;
}

function statusBadge(status) {
  const classes = {
    "Disetujui": "", "Selesai": "", "Menunggu": "pending", "Ditolak": "rejected",
    "Dibatalkan": "neutral", "Berhasil": "", "Gagal": "failed", "Tersedia": "", "Digunakan": "occupied", "Tidak aktif": "neutral"
  };
  return `<span class="status ${classes[status] || "neutral"}">${escapeHtml(status)}</span>`;
}

function searchable(value) {
  return String(value ?? "").toLocaleLowerCase("id").includes(state.search.trim().toLocaleLowerCase("id"));
}

function filteredCourts() {
  return state.data.courts.filter(court =>
    (state.sportFilter === "Semua olahraga" || court.sport === state.sportFilter) &&
    [court.name, court.sport, court.location, court.facilities, court.status].some(searchable)
  );
}

function filteredReservations(list = state.data.reservations) {
  return list.filter(item => {
    const court = courtFor(item.courtId);
    return [item.id, item.name, item.whatsapp, court?.name, court?.sport, item.date, item.status, item.paymentStatus].some(searchable);
  });
}

function courtRows(courts) {
  if (!courts.length) return `<tr><td colspan="7"><div class="empty-state"><strong>Lapangan belum ditemukan</strong>Coba ubah pencarian atau filter olahraga.</div></td></tr>`;
  const canManageCourts = ["ADMIN", "MANAGER"].includes(state.user?.role);
  return courts.map(court => `<tr>
    <td><strong>${escapeHtml(court.name)}</strong><small>${escapeHtml(court.id.toUpperCase())}</small></td>
    <td>${escapeHtml(court.sport)}</td><td>${escapeHtml(court.location)}</td>
    <td>${escapeHtml(court.facilities)}</td><td><strong>${money(court.price)}<small>/ jam</small></strong></td>
    <td>${statusBadge(court.status)}</td>
    <td><div class="table-actions"><button class="text-button" data-action="view-court" data-id="${escapeHtml(court.id)}">Detail</button>${canManageCourts ? `<button class="text-button" data-action="edit-court" data-id="${escapeHtml(court.id)}">Edit</button><button class="text-button" data-action="delete-court" data-id="${escapeHtml(court.id)}">Hapus</button>` : ""}</div></td>
  </tr>`).join("");
}

function reservationRows(reservations, includeActions = true) {
  if (!reservations.length) return `<tr><td colspan="${includeActions ? 7 : 6}"><div class="empty-state"><strong>Belum ada reservasi</strong>Reservasi baru akan muncul di sini.</div></td></tr>`;
  return reservations.map(item => {
    const court = courtFor(item.courtId);
    const actions = includeActions ? `<td><div class="table-actions">
      ${state.user?.role === "CUSTOMER"
        ? item.status === "Menunggu" ? `<button class="small-button danger-button" data-action="cancel-reservation" data-id="${escapeHtml(item.id)}">Batalkan</button>` : `<button class="text-button" data-action="view-reservation" data-id="${escapeHtml(item.id)}">Detail</button>`
        : item.status === "Disetujui" ? `<button class="small-button" data-action="${item.phase === "checked_in" ? "complete-reservation" : "check-in"}" data-id="${escapeHtml(item.id)}">${item.phase === "checked_in" ? "Selesai" : "Check-in"}</button><button class="text-button" data-action="view-reservation" data-id="${escapeHtml(item.id)}">Detail</button>`
        : item.status === "Menunggu" ? `<button class="small-button" data-action="approve" data-id="${escapeHtml(item.id)}">Setujui</button><button class="small-button danger-button" data-action="reject" data-id="${escapeHtml(item.id)}">Tolak</button>` : `<button class="text-button" data-action="view-reservation" data-id="${escapeHtml(item.id)}">Detail</button>`}
    </div></td>` : "";
    return `<tr>
      <td><strong>${escapeHtml(item.name)}</strong><small>${escapeHtml(item.id)}</small></td>
      <td><strong>${escapeHtml(court?.name || "Lapangan dihapus")}</strong><small>${escapeHtml(court?.sport || "—")}</small></td>
      <td>${formatDate(item.date, { day: "numeric", month: "short", year: "numeric" })}</td>
      <td>${escapeHtml(item.time)} · ${Number(item.duration)} jam</td>
      <td><strong>${money(item.total)}</strong></td>
      <td>${statusBadge(item.status)}${item.phase === "checked_in" ? ' <span class="status occupied">Check-in</span>' : ""}${item.equipmentText ? `<small>Peralatan: ${escapeHtml(item.equipmentText)}</small>` : ""}</td>${actions}
    </tr>`;
  }).join("");
}

function reservationTable(reservations, includeActions = true) {
  return `<div class="table-wrap"><table><thead><tr><th>Penyewa</th><th>Lapangan</th><th>Tanggal</th><th>Waktu</th><th>Total</th><th>Status</th>${includeActions ? "<th>Aksi</th>" : ""}</tr></thead><tbody>${reservationRows(reservations, includeActions)}</tbody></table></div>`;
}

function reservationSorted(list = state.data.reservations) {
  return [...list].sort((a, b) => `${b.date}${b.time}`.localeCompare(`${a.date}${a.time}`));
}

function chartMarkup(period = state.chartPeriod) {
  const now = new Date();
  const periods = period === "week"
    ? Array.from({ length: 7 }, (_, index) => {
      const date = new Date(now);
      date.setDate(now.getDate() - ((now.getDay() + 6) % 7) + index);
      return date;
    })
    : Array.from({ length: 6 }, (_, index) => new Date(now.getFullYear(), now.getMonth() - 5 + index, 1));
  const labels = periods.map(date => period === "week"
    ? new Intl.DateTimeFormat("id-ID", { weekday: "short" }).format(date)
    : new Intl.DateTimeFormat("id-ID", { month: "short" }).format(date));
  const values = periods.map(periodDate => state.data.reservations.filter(item => {
    if (item.status === "Ditolak") return false;
    const date = new Date(`${item.date}T12:00:00`);
    return period === "week"
      ? date.getFullYear() === periodDate.getFullYear() && date.getMonth() === periodDate.getMonth() && date.getDate() === periodDate.getDate()
      : date.getFullYear() === periodDate.getFullYear() && date.getMonth() === periodDate.getMonth();
  }).length);
  const width = 620, height = 190, left = 32, top = 14, chartWidth = 570, chartHeight = 135;
  const max = Math.max(4, ...values) * 1.18;
  const points = values.map((value, index) => {
    const x = left + (chartWidth / (values.length - 1)) * index;
    const y = top + chartHeight - (value / max) * chartHeight;
    return [x, y];
  });
  const path = points.map(([x, y], index) => `${index ? "L" : "M"}${x},${y}`).join(" ");
  const area = `${path} L${points[points.length - 1][0]},${top + chartHeight} L${left},${top + chartHeight} Z`;
  const grid = [0, 1, 2, 3].map(step => {
    const y = top + (chartHeight / 3) * step;
    return `<line class="chart-grid" x1="${left}" y1="${y}" x2="${left + chartWidth}" y2="${y}"/><text class="chart-label" x="0" y="${y + 3}">${Math.round(max * (3 - step) / 3)}</text>`;
  }).join("");
  const ticks = labels.map((label, index) => `<text class="chart-label" x="${points[index][0]}" y="${height - 5}" text-anchor="middle">${label}</text>`).join("");
  const circles = points.map(([x, y]) => `<circle class="chart-point" cx="${x}" cy="${y}" r="4"/>`).join("");
  return `<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="Grafik jumlah reservasi berdasarkan ${period === "week" ? "hari dalam minggu" : "bulan"}">
    <defs><linearGradient id="chartFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#6b9b74" stop-opacity=".24"/><stop offset="100%" stop-color="#6b9b74" stop-opacity=".01"/></linearGradient></defs>
    ${grid}<path class="chart-area" d="${area}"/><path class="chart-line" d="${path}"/>${circles}${ticks}
  </svg>`;
}

function renderDashboard() {
  const isCustomer = state.user?.role === "CUSTOMER";
  const today = localDateString();
  const totalRevenue = state.data.reservations.filter(item => item.paymentStatus === "Berhasil").reduce((sum, item) => sum + Number(item.total || 0), 0);
  const occupiedNow = state.data.reservations.filter(item => item.date === today && ["Disetujui", "Selesai"].includes(item.status) && timeInRange(item, new Date())).length;
  const availableCount = state.data.courts.filter(court => court.status === "Tersedia").length;
  const todayReservations = reservationSorted(state.data.reservations.filter(item => item.date === today));
  const activity = reservationSorted().slice(0, 4);
  return `${pageHeading(isCustomer ? "Selamat datang di ARENA RAKET." : "Kelola lapangan. Mulai permainan.", isCustomer ? "Temukan lapangan, cek jadwal, dan pantau reservasi Anda." : "Pantau penyewaan, reservasi, dan ketersediaan fasilitas olahraga.", isCustomer ? primaryAction("Buat reservasi", "new-booking") : "")}
    <div class="banner-date"><span>▦</span><strong>${formatDate(today, { weekday: "long", day: "numeric", month: "long", year: "numeric" })}</strong><span class="spacer"></span><small>Jam operasional&nbsp; 08.00–21.00 WIB</small></div>
    <section class="hero-panel"><div class="hero-copy"><p class="eyebrow">ARENA RAKET SPORTS CENTER</p><h2>${isCustomer ? "Waktunya turun ke lapangan." : "Waktunya kelola operasional."}</h2><p>${isCustomer ? "Temukan fasilitas, cek jadwal, dan kelola reservasi Anda." : "Satu dashboard untuk mengelola reservasi, jadwal, dan fasilitas olahraga."}</p><button class="primary-button" data-page="schedule">Lihat jadwal <span>→</span></button></div><div class="hero-art" aria-hidden="true"><div class="hero-orbit"></div><div class="hero-orbit"></div><div class="hero-ball">◉</div></div></section>
    <section class="stats-grid">
      <article class="stat-card"><div class="stat-top"><span>Total lapangan</span><span class="stat-icon">${icon("court")}</span></div><strong class="stat-value">${state.data.courts.length}</strong><small class="stat-caption">Fasilitas olahraga terdaftar</small></article>
      <article class="stat-card"><div class="stat-top"><span>Tersedia sekarang</span><span class="stat-icon">${icon("check")}</span></div><strong class="stat-value">${Math.max(0, availableCount - occupiedNow)}</strong><small class="stat-caption">Siap untuk dipesan</small></article>
      <article class="stat-card"><div class="stat-top"><span>${isCustomer ? "Reservasi Anda" : "Reservasi hari ini"}</span><span class="stat-icon">${icon("calendar")}</span></div><strong class="stat-value">${isCustomer ? state.data.reservations.length : state.data.reservations.filter(item => item.date === today).length}</strong><small class="stat-caption">${pendingCount()} menunggu persetujuan</small></article>
      ${isCustomer ? "" : `<article class="stat-card"><div class="stat-top"><span>Total pendapatan</span><span class="stat-icon amber">${icon("wallet")}</span></div><strong class="stat-value" style="font-size:clamp(16px,1.8vw,21px)">${money(totalRevenue)}</strong><small class="stat-caption">Pembayaran berhasil</small></article>`}
    </section>
    <div class="dashboard-grid">
      <section class="panel"><div class="panel-head"><div><h2>Statistik penyewaan</h2><p>Jumlah reservasi pada periode yang dipilih</p></div><div><button class="chart-pill${state.chartPeriod === "week" ? " active" : ""}" data-action="chart-period" data-period="week">Minggu</button> <button class="chart-pill${state.chartPeriod === "month" ? " active" : ""}" data-action="chart-period" data-period="month">Bulan</button></div></div><div class="chart-wrap">${chartMarkup()}</div></section>
      <section class="panel"><div class="panel-head"><div><h2>${isCustomer ? "Status reservasi Anda" : "Aktivitas terbaru"}</h2><p>${isCustomer ? "Pantau status terbaru permintaan penyewaan." : "Pembaruan reservasi di ARENA RAKET"}</p></div><button class="text-button" data-page="${isCustomer ? "reservations" : "approvals"}">Lihat semua →</button></div><div class="panel-body activity-list">
        ${activity.length ? activity.map(item => `<div class="activity-item"><span class="activity-dot ${item.status === "Menunggu" ? "pending" : item.status === "Ditolak" ? "rejected" : ""}"></span><div><strong>${escapeHtml(item.status === "Menunggu" ? "Permintaan reservasi baru" : `Reservasi ${item.status.toLocaleLowerCase("id")}`)}</strong><small>${escapeHtml(item.name)} · ${escapeHtml(courtFor(item.courtId)?.name || "Lapangan dihapus")}</small></div><span class="activity-time">${formatDate(item.date, { day: "numeric", month: "short" })}</span></div>`).join("") : `<div class="empty-state">Belum ada aktivitas.</div>`}
      </div></section>
    </div>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Reservasi hari ini</h2><p>Jadwal bermain dan penyewaan lapangan hari ini</p></div><button class="text-button" data-page="reservations">Lihat semua ↗</button></div>${reservationTable(filteredReservations(todayReservations), false)}</section>
    <div class="availability-banner"><div><h3>Satu tempat untuk semua informasi lapangan.</h3><p>${availableCount} lapangan siap digunakan. Cek jadwal dan atur sesi bermain berikutnya.</p></div><button class="primary-button" data-page="schedule">Lihat jadwal <span>→</span></button></div>`;
}

function renderFields() {
  const courts = filteredCourts();
  const sports = ["Semua olahraga", ...SPORTS];
  const canManageCourts = ["ADMIN", "MANAGER"].includes(state.user?.role);
  return `${pageHeading("Data lapangan", canManageCourts ? "Kelola informasi, tarif, fasilitas, dan status setiap lapangan." : "Lihat fasilitas, detail, dan harga sewa lapangan.", `${canManageCourts ? primaryAction("Tambah lapangan", "add-court") : ""}<button class="secondary-button" data-page="schedule">Lihat jadwal →</button>`)}
    <div class="sport-summary">
      <div><span class="stat-icon">${icon("court")}</span><span><strong>${state.data.courts.length}</strong><small>Total lapangan</small></span></div>
      <div><span class="stat-icon">${icon("check")}</span><span><strong>${state.data.courts.filter(court => court.location.startsWith("Indoor")).length}</strong><small>Indoor</small></span></div>
      <div><span class="stat-icon">${icon("chart")}</span><span><strong>${state.data.courts.filter(court => court.location.startsWith("Outdoor")).length}</strong><small>Outdoor</small></span></div>
    </div>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Semua lapangan</h2><p>Informasi fasilitas dan tarif sewa per jam</p></div><div class="table-tools"><select class="filter-select" id="sportFilter" aria-label="Filter jenis olahraga">${sports.map(sport => `<option${state.sportFilter === sport ? " selected" : ""}>${escapeHtml(sport)}</option>`).join("")}</select><span class="form-hint">${courts.length} lapangan</span></div></div>
    <div class="table-wrap"><table><thead><tr><th>Nama lapangan</th><th>Jenis olahraga</th><th>Lokasi</th><th>Fasilitas</th><th>Tarif / jam</th><th>Status</th><th>Aksi</th></tr></thead><tbody>${courtRows(courts)}</tbody></table></div></section>
    ${canManageCourts ? `<div class="availability-banner"><div><h3>Kelola dengan lebih mudah.</h3><p>Tambahkan fasilitas baru atau perbarui status ketersediaan kapan saja.</p></div>${primaryAction("Tambah lapangan", "add-court")}</div>` : ""}`;
}

function hasConflict(courtId, date, time, duration = 1, exceptId = "") {
  const start = Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
  const end = start + Number(duration) * 60;
  const others = state.user?.role === "CUSTOMER" ? (state.data.busy || []) : [];
  const overlapsOther = others.some(slot => {
    if (slot.courtId !== courtId || slot.date !== date) return false;
    const bookedStart = Number(slot.time.slice(0, 2)) * 60 + Number(slot.time.slice(3, 5));
    return start < bookedStart + Number(slot.duration) * 60 && end > bookedStart;
  });
  if (overlapsOther) return true;
  return state.data.reservations.some(item => {
    if (item.id === exceptId || item.courtId !== courtId || item.date !== date || ["Ditolak", "Dibatalkan"].includes(item.status)) return false;
    const bookedStart = Number(item.time.slice(0, 2)) * 60 + Number(item.time.slice(3, 5));
    const bookedEnd = bookedStart + Number(item.duration) * 60;
    return start < bookedEnd && end > bookedStart;
  });
}

function renderSchedule() {
  const canBook = state.user?.role === "CUSTOMER";
  const sportList = ["Semua olahraga", ...SPORTS];
  const courts = state.data.courts.filter(court => court.status === "Tersedia" && (state.sportFilter === "Semua olahraga" || court.sport === state.sportFilter) && [court.name, court.sport].some(searchable));
  const rows = courts.map(court => `<div class="court-schedule"><div class="court-schedule-name"><strong>${escapeHtml(court.name)}</strong><small>${escapeHtml(court.sport)} · ${money(court.price)}/jam</small></div><div class="slot-list">${TIMES.map(time => {
    const reserved = hasConflict(court.id, state.scheduleDate, time);
    const isPast = state.scheduleDate === localDateString() && Number(time.slice(0, 2)) <= new Date().getHours();
    const disabled = reserved || isPast || !canBook;
    return `<button class="time-slot${reserved ? " booked" : isPast ? " closed" : ""}" ${disabled ? "disabled" : `data-action="book-slot" data-court-id="${escapeHtml(court.id)}" data-time="${time}"`} title="${reserved ? "Sudah dipesan" : isPast ? "Waktu sudah lewat" : "Pilih jadwal"}">${time}</button>`;
  }).join("")}</div></div>`).join("");
  return `${pageHeading("Jadwal lapangan", "Pilih tanggal dan jenis olahraga untuk melihat ketersediaan secara langsung.", canBook ? primaryAction("Buat reservasi", "new-booking") : "")}
    <section class="sport-summary">
      <div><span class="stat-icon">${icon("calendar")}</span><span><strong>${formatDate(state.scheduleDate, { day: "numeric", month: "short" })}</strong><small>Tanggal dipilih</small></span></div>
      <div><span class="stat-icon">${icon("check")}</span><span><strong>${courts.length}</strong><small>Lapangan tersedia</small></span></div>
      <div><span class="stat-icon">${icon("clock")}</span><span><strong>08.00–21.00</strong><small>Jam operasional</small></span></div>
    </section>
    <div class="schedule-layout"><section class="panel"><div class="panel-head"><div><h2>Jadwal penyewaan</h2><p>Pilih slot yang tersedia untuk mulai memesan</p></div><div class="table-tools"><select class="filter-select" id="sportFilter" aria-label="Pilih jenis olahraga">${sportList.map(sport => `<option${state.sportFilter === sport ? " selected" : ""}>${escapeHtml(sport)}</option>`).join("")}</select><input class="filter-date" id="scheduleDate" type="date" min="${localDateString()}" value="${escapeHtml(state.scheduleDate)}" aria-label="Tanggal penyewaan"></div></div>
      <div class="schedule-day"><strong>${formatDate(state.scheduleDate, { weekday: "long", day: "numeric", month: "long", year: "numeric" })}</strong><small>Slot per jam · WIB</small></div>
      <div class="schedule-grid">${rows || `<div class="empty-state"><strong>Tidak ada lapangan untuk filter ini</strong>Pilih olahraga lain atau tambah lapangan baru.</div>`}</div>
      <div class="slot-legend"><span class="legend-item"><i class="legend-dot"></i>Tersedia</span><span class="legend-item"><i class="legend-dot booked"></i>Sudah dipesan</span><span class="legend-item"><i class="legend-dot closed"></i>Lewat / tutup</span></div>
    </section><aside class="panel booking-summary"><h2>Informasi jadwal</h2><p>${canBook ? "Reservasi akan menunggu persetujuan pengelola. Slot hanya terkunci setelah permintaan dikirim." : "Lihat status ketersediaan dan jadwal penggunaan lapangan."}</p><div class="summary-row"><span>Tanggal</span><strong>${formatDate(state.scheduleDate, { day: "numeric", month: "long", year: "numeric" })}</strong></div><div class="summary-row"><span>Waktu tersedia</span><strong>08.00–21.00 WIB</strong></div><div class="summary-row"><span>Jenis olahraga</span><strong>${escapeHtml(state.sportFilter)}</strong></div><div class="field-status-card"><strong>${canBook ? "✓ Pilih jam untuk melanjutkan" : "Jadwal lapangan"}</strong>${canBook ? "Slot berwarna hijau masih tersedia. Jadwal dan status reservasi diperbarui otomatis." : "Slot hijau tersedia untuk dipesan oleh pelanggan."}</div>${canBook ? `<button class="primary-button" style="width:100%;margin-top:13px" data-action="new-booking">Pilih lapangan <span>→</span></button>` : ""}</aside></div>`;
}

function equipmentFields(sport) {
  const items = (state.data.equipment || []).filter(item => !sport || item.sport === sport);
  if (!items.length) return '<small class="form-hint">Belum ada peralatan sewa untuk olahraga ini.</small>';
  return items.map(item => `<label class="equipment-item"><span><strong>${escapeHtml(item.name)}</strong><small>${money(item.rate)} / sesi · stok ${item.stock}</small></span><input class="equipment-qty" type="number" min="0" max="${Math.min(20, item.stock)}" value="0" data-id="${escapeHtml(item.id)}" data-rate="${item.rate}" aria-label="Jumlah ${escapeHtml(item.name)}"></label>`).join("");
}

function selectedEquipment() {
  return [...document.querySelectorAll(".equipment-qty")].map(input => ({ id: Number(input.dataset.id), quantity: Number(input.value) || 0, rate: Number(input.dataset.rate) })).filter(item => item.quantity > 0);
}

function courtOptions(sport, selectedId) {
  return state.data.courts.filter(court => court.status === "Tersedia" && (!sport || court.sport === sport))
    .map(court => `<option value="${escapeHtml(court.id)}"${court.id === selectedId ? " selected" : ""}>${escapeHtml(court.name)} — ${escapeHtml(court.location)}</option>`).join("");
}

function renderReservations() {
  if (state.user?.role !== "CUSTOMER") {
    const reservations = filteredReservations(reservationSorted());
    return `${pageHeading("Reservasi pelanggan", "Lihat seluruh permintaan penyewaan dan kelola persetujuannya.")}
      <section class="panel table-panel"><div class="panel-head"><div><h2>Semua reservasi</h2><p>Data reservasi seluruh pelanggan</p></div><span class="form-hint">${reservations.length} reservasi</span></div>${reservationTable(reservations)}</section>`;
  }
  const draft = state.bookingDraft || {};
  const sports = SPORTS;
  const selectedCourt = courtFor(draft.courtId) || state.data.courts.find(court => court.sport === draft.sport) || state.data.courts[0];
  const selectedSport = draft.sport || selectedCourt?.sport || sports[0] || "";
  const selectedCourtId = draft.courtId || selectedCourt?.id || "";
  const date = draft.date || localDateString();
  const time = draft.time || TIMES[0];
  const duration = Number(draft.duration) || 1;
  const total = (selectedCourt?.price || 0) * duration;
  const reservations = filteredReservations(reservationSorted());
  return `${pageHeading("Reservasi saya", "Buat permintaan penyewaan dan pantau seluruh reservasi pelanggan.", `<button class="secondary-button" data-page="schedule">▦ &nbsp;Lihat jadwal</button>`)}
    <div class="process-steps"><div class="process-step active"><span class="step-number">1</span>Detail reservasi</div><div class="process-step"><span class="step-number">2</span>Tinjau & kirim</div><div class="process-step"><span class="step-number">3</span>Menunggu persetujuan</div></div>
    <div class="booking-layout"><form class="panel form-panel" id="bookingForm">
      <h2>Detail reservasi</h2><p>Lengkapi detail penyewaan dan jadwal bermain Anda.</p>
      <div class="form-grid">
        <div class="form-field"><label for="renterName">Nama penyewa *</label><input id="renterName" name="name" required maxlength="80" value="${escapeHtml(state.user.name)}" placeholder="Masukkan nama lengkap"></div>
        <div class="form-field"><label for="renterPhone">Nomor WhatsApp *</label><input id="renterPhone" name="whatsapp" required inputmode="tel" pattern="[0-9+\\(\\)\\- ]{8,20}" placeholder="08xxxxxxxxxx"><small class="form-hint">Gunakan nomor yang dapat dihubungi.</small></div>
        <div class="form-field"><label for="bookingSport">Jenis olahraga *</label><select id="bookingSport" name="sport" required>${sports.map(sport => `<option${sport === selectedSport ? " selected" : ""}>${escapeHtml(sport)}</option>`).join("")}</select></div>
        <div class="form-field"><label for="bookingCourt">Pilihan lapangan *</label><select id="bookingCourt" name="courtId" required>${courtOptions(selectedSport, selectedCourtId)}</select></div>
        <div class="form-field"><label for="bookingDate">Tanggal penyewaan *</label><input id="bookingDate" name="date" type="date" min="${localDateString()}" value="${escapeHtml(date)}" required></div>
        <div class="form-field"><label for="bookingTime">Jam mulai *</label><select id="bookingTime" name="time" required>${TIMES.map(slot => `<option value="${slot}"${slot === time ? " selected" : ""}>${slot} WIB</option>`).join("")}</select></div>
        <div class="form-field"><label for="bookingDuration">Durasi sewa *</label><select id="bookingDuration" name="duration">${[1, 2, 3, 4].map(hours => `<option value="${hours}"${hours === duration ? " selected" : ""}>${hours} jam</option>`).join("")}</select></div>
        <div class="form-field"><label for="bookingPlayers">Jumlah pemain</label><input id="bookingPlayers" name="players" type="number" min="1" max="50" value="4"></div>
        <div class="form-field"><label for="bookingMethod">Metode pembayaran *</label><select id="bookingMethod" name="method"><option>Transfer Bank</option><option>E-Wallet</option><option>Pembayaran langsung</option><option>QRIS</option></select></div>
        <div class="form-field full"><label>Sewa peralatan (opsional)</label><div class="equipment-list" id="equipmentList">${equipmentFields(selectedSport)}</div><small class="form-hint">Tarif sewa per sesi. Stok diperiksa ulang saat reservasi dikirim.</small></div>
        <div class="form-field full"><label for="bookingNotes">Catatan penyewaan</label><textarea id="bookingNotes" name="notes" maxlength="300" placeholder="Tambahkan catatan (opsional)"></textarea></div>
      </div>
      <div class="modal-actions"><button type="reset" class="secondary-button">Kosongkan</button><button type="submit" class="primary-button">Konfirmasi reservasi <span>→</span></button></div>
    </form>
    <aside class="panel booking-total-card"><h2>Ringkasan pemesanan</h2><p>Pastikan detail reservasi sudah sesuai.</p><div class="summary-row"><span>Lapangan</span><strong id="summaryCourt">${escapeHtml(selectedCourt?.name || "Pilih lapangan")}</strong></div><div class="summary-row"><span>Tarif</span><strong id="summaryRate">${money(selectedCourt?.price || 0)} / jam</strong></div><div class="summary-row"><span>Tanggal</span><strong id="summaryDate">${formatDate(date, { day: "numeric", month: "long", year: "numeric" })}</strong></div><div class="summary-row"><span>Waktu</span><strong id="summaryTime">${escapeHtml(time)} · ${duration} jam</strong></div><div class="summary-row"><span>Sewa peralatan</span><strong id="summaryEquipment">Rp 0</strong></div><div class="summary-total"><span>Total biaya</span><strong id="summaryTotal">${money(total)}</strong></div><div class="field-status-card"><strong>✓ Siap untuk diajukan</strong>Slot akan diperiksa kembali saat Anda mengonfirmasi. Reservasi membutuhkan persetujuan pengelola.</div><p style="margin-top:14px;color:#95a39c;font-size:8px;line-height:1.6">* Reservasi dan pembayaran awal masuk ke MySQL setelah Anda mengonfirmasi.</p></aside></div>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Reservasi saya</h2><p>Status terbaru permintaan penyewaan akun Anda</p></div><span class="form-hint">${reservations.length} reservasi</span></div>${reservationTable(reservations, true)}</section>`;
}

function renderHistory() {
  const history = filteredReservations(reservationSorted());
  return `${pageHeading("Riwayat penyewaan", "Lihat semua aktivitas dan status reservasi yang pernah dibuat.", `<button class="secondary-button" data-action="export-csv">Unduh laporan CSV ↓</button>`)}
    <section class="stats-grid">
      <article class="stat-card"><div class="stat-top"><span>Total reservasi</span><span class="stat-icon">${icon("ticket")}</span></div><strong class="stat-value">${state.data.reservations.length}</strong><small class="stat-caption">Semua permintaan</small></article>
      <article class="stat-card"><div class="stat-top"><span>Disetujui / selesai</span><span class="stat-icon">${icon("check")}</span></div><strong class="stat-value">${state.data.reservations.filter(item => ["Disetujui", "Selesai"].includes(item.status)).length}</strong><small class="stat-caption">Reservasi aktif dan selesai</small></article>
      <article class="stat-card"><div class="stat-top"><span>Menunggu</span><span class="stat-icon amber">${icon("clock")}</span></div><strong class="stat-value">${pendingCount()}</strong><small class="stat-caption">Perlu persetujuan</small></article>
      <article class="stat-card"><div class="stat-top"><span>Ditolak</span><span class="stat-icon amber">${icon("check")}</span></div><strong class="stat-value">${state.data.reservations.filter(item => item.status === "Ditolak").length}</strong><small class="stat-caption">Permintaan tidak disetujui</small></article>
    </section>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Semua riwayat</h2><p>Informasi tanggal, lapangan, durasi, biaya, dan status reservasi</p></div></div>${reservationTable(history, false)}</section>`;
}

// Setujui: kalau pembayaran non-tunai belum diverifikasi, selesaikan lewat satu jendela.
function requestApproval(id) {
  const item = state.data.reservations.find(reservation => reservation.id === id);
  if (!item) return;
  if (item.paymentStatus === "Berhasil" || item.method === "Pembayaran langsung") {
    modal.close();
    updateReservationStatus(id, "Disetujui");
    return;
  }
  const info = item.hasProof
    ? `<p>Pelanggan sudah mengunggah bukti. <a class="text-button" href="${escapeHtml(proofUrl(item.id))}" target="_blank" rel="noopener">Lihat bukti</a></p><p>Lanjutkan hanya jika uang sudah benar-benar masuk.</p>`
    : `<p><strong>Pelanggan belum mengunggah bukti pembayaran.</strong></p><p>Kalau pelanggan sudah membayar tunai di tempat, lanjutkan dengan tombol di bawah (metode diubah menjadi Pembayaran langsung). Kalau belum membayar, tutup dan tunggu buktinya.</p>`;
  showModal("Pembayaran belum diverifikasi", `<p>${escapeHtml(item.name)} · ${money(item.total)} · ${escapeHtml(item.method)}</p>${info}
    <div class="modal-actions"><button class="secondary-button" data-action="close-modal">Tutup</button><button class="primary-button" data-action="verify-approve" data-id="${escapeHtml(item.id)}">${item.hasProof ? "Verifikasi &amp; setujui" : "Terima tunai &amp; setujui"}</button></div>`, "PERSETUJUAN");
}

async function verifyAndApprove(id) {
  const item = state.data.reservations.find(reservation => reservation.id === id);
  if (!item) return;
  modal.close();
  try {
    const method = item.hasProof ? item.method : "Pembayaran langsung";
    const result = await arenaApi("update_payment", { id, status: "Berhasil", method });
    state.data = result.data;
    await updateReservationStatus(id, "Disetujui");
  } catch (error) {
    console.error("ARENA RAKET: approval failed.", error);
    toast(error.message || "Reservasi gagal disetujui.", "error");
  }
}

function proofUrl(code) {
  return new URL(`arena_proof.php?code=${encodeURIComponent(code)}`, arenaBaseUrl).href;
}

function paymentActions(item, canManage) {
  const id = escapeHtml(item.id);
  const proofLink = item.hasProof ? `<a class="text-button" href="${escapeHtml(proofUrl(item.id))}" target="_blank" rel="noopener">Lihat bukti</a>` : "";
  if (canManage) {
    const mark = item.paymentStatus !== "Berhasil" ? `<button class="small-button" data-action="mark-paid" data-id="${id}">Tandai berhasil</button>` : statusBadge("Berhasil");
    return `<div class="table-actions">${mark}${proofLink || (item.method !== "Pembayaran langsung" ? '<small class="form-hint">Belum ada bukti</small>' : "")}</div>`;
  }
  if (item.method === "Pembayaran langsung") return "Bayar di tempat";
  if (item.paymentStatus === "Berhasil") return statusBadge("Berhasil");
  if (!["Menunggu", "Disetujui"].includes(item.status)) return "—";
  return `<div class="table-actions"><button class="small-button" data-action="upload-proof" data-id="${id}">${item.hasProof ? "Ganti bukti" : "Unggah bukti"}</button>${proofLink}</div>`;
}

function showProofForm(id) {
  const item = state.data.reservations.find(reservation => reservation.id === id);
  if (!item) return;
  showModal("Unggah bukti pembayaran", `<form id="proofForm" data-id="${escapeHtml(id)}">
    <p class="form-hint">Reservasi ${escapeHtml(id)} · ${money(item.total)} via ${escapeHtml(item.method)}</p>
    <div class="form-field full"><label for="proofFile">Berkas bukti (JPG, PNG, atau PDF, maksimum 2 MB) *</label><input id="proofFile" name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required></div>
    <div class="modal-actions"><button type="button" class="secondary-button" data-action="close-modal">Batal</button><button class="primary-button" type="submit">Kirim bukti</button></div></form>`, "PEMBAYARAN");
}

async function uploadProof(form) {
  const file = form.elements.proof.files[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) { toast("Ukuran berkas maksimum 2 MB.", "error"); return; }
  const body = new FormData();
  body.append("code", form.dataset.id);
  body.append("proof", file);
  try {
    await ensureArenaCsrfToken();
    const response = await fetch(new URL("arena_proof.php", arenaBaseUrl), { method: "POST", credentials: "same-origin", headers: { "X-CSRF-Token": state.csrfToken }, body });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || "Bukti gagal diunggah.");
    await refreshDatabaseData();
    modal.close();
    render();
    toast("Bukti pembayaran berhasil diunggah. Menunggu verifikasi pengelola.");
  } catch (error) {
    console.error("ARENA RAKET: proof upload failed.", error);
    toast(error.message || "Bukti gagal diunggah.", "error");
  }
}

async function progressReservation(id, step) {
  const label = step === "check_in" ? "Check-in pelanggan untuk reservasi ini?" : "Tandai reservasi ini selesai?";
  if (!window.confirm(label)) return;
  try {
    const result = await arenaApi("update_reservation_progress", { id, step });
    state.data = result.data;
    render();
    toast(step === "check_in" ? "Check-in berhasil dicatat." : "Reservasi ditandai selesai.");
  } catch (error) {
    console.error("ARENA RAKET: reservation progress failed.", error);
    toast(error.message || "Status reservasi gagal diperbarui.", "error");
  }
}

function renderPayments() {
  const canManagePayments = ["ADMIN", "MANAGER"].includes(state.user?.role);
  const list = filteredReservations(reservationSorted());
  const successful = state.data.reservations.filter(item => item.paymentStatus === "Berhasil").reduce((sum, item) => sum + Number(item.total || 0), 0);
  const waiting = state.data.reservations.filter(item => item.paymentStatus === "Menunggu").length;
  const methods = ["Transfer Bank", "E-Wallet", "Pembayaran langsung", "QRIS"];
  const methodCount = new Set(state.data.reservations.map(item => item.method)).size;
  const emptyMessage = state.data.reservations.length
    ? `<strong>Data pembayaran tidak ditemukan</strong>Ubah pencarian untuk melihat transaksi.`
    : `<strong>Belum ada transaksi pembayaran</strong>Konfirmasi reservasi terlebih dahulu. Pembayaran awal akan otomatis disimpan ke MySQL.`;
  const rows = list.length ? list.map(item => `<tr><td><strong>${escapeHtml(item.id)}</strong><small>${formatDate(item.date, { day: "numeric", month: "short", year: "numeric" })}</small></td><td><strong>${escapeHtml(item.name)}</strong><small>${escapeHtml(item.whatsapp)}</small></td><td><strong>${escapeHtml(courtFor(item.courtId)?.name || "Lapangan dihapus")}</strong><small>${escapeHtml(courtFor(item.courtId)?.sport || "—")}</small></td><td><strong>${money(item.total)}</strong></td><td>${canManagePayments ? `<select class="filter-select payment-method" data-id="${escapeHtml(item.id)}" aria-label="Metode pembayaran ${escapeHtml(item.id)}">${methods.map(method => `<option${item.method === method ? " selected" : ""}>${method}</option>`).join("")}</select>` : escapeHtml(item.method)}</td><td>${canManagePayments ? `<select class="filter-select payment-status" data-id="${escapeHtml(item.id)}" aria-label="Status pembayaran ${escapeHtml(item.id)}">${["Menunggu", "Berhasil", "Gagal"].map(status => `<option${item.paymentStatus === status ? " selected" : ""}>${status}</option>`).join("")}</select>` : statusBadge(item.paymentStatus)}</td><td>${paymentActions(item, canManagePayments)}</td></tr>`).join("") : `<tr><td colspan="7"><div class="empty-state">${emptyMessage}</div></td></tr>`;
  return `${pageHeading("Pembayaran", "Pantau metode, status, dan total transaksi penyewaan.", `<button class="secondary-button" data-action="export-csv">Unduh laporan CSV ↓</button>`)}
    <div class="report-grid"><article class="report-stat"><span>Total pembayaran berhasil</span><strong>${money(successful)}</strong></article><article class="report-stat"><span>Menunggu pembayaran</span><strong>${waiting} transaksi</strong></article><article class="report-stat"><span>Metode pembayaran</span><strong>${methodCount} metode</strong></article></div>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Semua transaksi</h2><p>Transfer bank, e-wallet, dan pembayaran langsung</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>No. transaksi</th><th>Nama penyewa</th><th>Nama lapangan</th><th>Total pembayaran</th><th>Metode</th><th>Status pembayaran</th><th>Aksi</th></tr></thead><tbody>${rows}</tbody></table></div></section>`;
}

function renderApprovals() {
  const list = filteredReservations(reservationSorted().filter(item => item.status === "Menunggu"));
  return `${pageHeading("Persetujuan reservasi", "Tinjau permintaan baru dan kelola status persetujuan pelanggan.", `<span class="status pending">${pendingCount()} menunggu</span>`)}
    <div class="inline-alert">Periksa jadwal lapangan sebelum menyetujui. Slot yang disetujui akan ditandai sebagai sudah dipesan.</div>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Permintaan menunggu</h2><p>Reservasi membutuhkan tindakan pengelola</p></div></div>${reservationTable(list)}</section>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Baru diproses</h2><p>Reservasi yang sudah mendapat keputusan</p></div></div>${reservationTable(filteredReservations(reservationSorted().filter(item => item.status !== "Menunggu")).slice(0, 5), false)}</section>`;
}

function renderReports() {
  const total = state.data.reservations.length;
  const approved = state.data.reservations.filter(item => ["Disetujui", "Selesai"].includes(item.status)).length;
  const revenue = state.data.reservations.filter(item => item.paymentStatus === "Berhasil").reduce((sum, item) => sum + Number(item.total || 0), 0);
  const sportTotals = SPORTS.map(sport => {
    const reservations = state.data.reservations.filter(item => courtFor(item.courtId)?.sport === sport);
    return { sport, count: reservations.length, revenue: reservations.reduce((sum, item) => sum + Number(item.total || 0), 0) };
  }).filter(item => item.count > 0).sort((a, b) => b.count - a.count);
  const sportRows = sportTotals.length ? sportTotals.map(item => `<tr><td><strong>${escapeHtml(item.sport)}</strong></td><td>${item.count}</td><td><strong>${money(item.revenue)}</strong></td><td>${total ? Math.round(item.count / total * 100) : 0}%</td></tr>`).join("") : `<tr><td colspan="4"><div class="empty-state">Belum ada data untuk ditampilkan.</div></td></tr>`;
  return `${pageHeading("Laporan penyewaan", "Ringkasan performa fasilitas dan pendapatan dari seluruh reservasi.", `<button class="primary-button" data-action="export-csv">Unduh laporan CSV ↓</button>`)}
    <div class="report-grid"><article class="report-stat"><span>Total reservasi</span><strong>${total}</strong></article><article class="report-stat"><span>Reservasi disetujui</span><strong>${approved}</strong></article><article class="report-stat"><span>Pendapatan dibayar</span><strong>${money(revenue)}</strong></article></div>
    <section class="panel"><div class="panel-head"><div><h2>Tren penyewaan</h2><p>Perbandingan reservasi pada minggu dan bulan</p></div><div><button class="chart-pill${state.chartPeriod === "week" ? " active" : ""}" data-action="chart-period" data-period="week">Minggu</button> <button class="chart-pill${state.chartPeriod === "month" ? " active" : ""}" data-action="chart-period" data-period="month">Bulan</button></div></div><div class="chart-wrap">${chartMarkup()}</div></section>
    <section class="panel table-panel"><div class="panel-head"><div><h2>Performa per olahraga</h2><p>Distribusi aktivitas dan nilai transaksi</p></div></div><div class="table-wrap"><table><thead><tr><th>Jenis olahraga</th><th>Reservasi</th><th>Total nilai</th><th>Porsi reservasi</th></tr></thead><tbody>${sportRows}</tbody></table></div></section>`;
}

function renderSettings() {
  return `${pageHeading("Pengaturan", "Kelola profil pengelola dan data aplikasi ARENA RAKET.")}
    <div class="settings-layout"><section class="panel settings-card"><h2>Profil pengelola</h2><p>Informasi ini digunakan pada ringkasan aplikasi.</p>
      <form id="settingsForm"><div class="form-grid"><div class="form-field"><label for="settingsName">${state.user ? "Nama akun" : "Nama pengelola"}</label><input id="settingsName" name="name" value="${escapeHtml(state.settings.name)}" maxlength="80" required${state.user ? " readonly" : ""}></div><div class="form-field"><label for="settingsCenter">Nama pusat olahraga</label><input id="settingsCenter" name="center" value="${escapeHtml(state.settings.center)}" maxlength="80" required></div><div class="form-field"><label for="settingsWhatsapp">Nomor WhatsApp pusat</label><input id="settingsWhatsapp" name="whatsapp" inputmode="tel" value="${escapeHtml(state.settings.whatsapp)}" placeholder="08xxxxxxxxxx"></div></div><div class="modal-actions"><button class="primary-button" type="submit">Simpan pengaturan</button></div></form>
    </section><aside class="panel settings-card"><h2>Database ARENA RAKET</h2><p>Data aplikasi tersimpan di MySQL dan dapat digunakan kembali saat Anda masuk.</p><div class="summary-row"><span>Lapangan</span><strong>${state.data.courts.length}</strong></div><div class="summary-row"><span>Reservasi akun ini</span><strong>${state.data.reservations.length}</strong></div><div class="summary-row"><span>Metode simpan</span><strong>MySQL</strong></div></aside></div>`;
}

function timeInRange(item, date) {
  const current = date.getHours() * 60 + date.getMinutes();
  const start = Number(item.time.slice(0, 2)) * 60 + Number(item.time.slice(3, 5));
  return current >= start && current < start + Number(item.duration) * 60;
}

function showModal(title, content, eyebrow = "ARENA RAKET") {
  document.getElementById("modalTitle").textContent = title;
  document.getElementById("modalEyebrow").textContent = eyebrow;
  document.getElementById("modalContent").innerHTML = content;
  modal.showModal();
}

function showCourtForm(court = null) {
  const editing = Boolean(court);
  showModal(editing ? "Edit lapangan" : "Tambah lapangan", `<form id="courtForm" data-id="${escapeHtml(court?.id || "")}">
    <div class="form-grid">    <div class="form-field full"><label for="courtName">Nama lapangan *</label><input id="courtName" name="name" required maxlength="80" value="${escapeHtml(court?.name || "")}" placeholder="Contoh: Lapangan Badminton 02"></div>
    <div class="form-field"><label for="courtSport">Jenis olahraga *</label><select id="courtSport" name="sport" required>${SPORTS.map(sport => `<option${court?.sport === sport ? " selected" : ""}>${sport}</option>`).join("")}</select></div>
    <div class="form-field"><label for="courtPrice">Tarif per jam (Rp) *</label><input id="courtPrice" name="price" type="number" min="1" step="1000" required value="${escapeHtml(court?.price || "")}" placeholder="150000"></div>
    <div class="form-field"><label for="courtArea">Area *</label><select id="courtArea" name="area">${["Indoor", "Outdoor"].map(area => `<option${court?.location.startsWith(area) ? " selected" : ""}>${area}</option>`).join("")}</select></div>
    <div class="form-field"><label for="courtBuilding">Lokasi / gedung</label><input id="courtBuilding" name="building" value="${escapeHtml(court?.location.split("·")[1]?.trim() || "Gedung A")}" maxlength="50"></div>
    <div class="form-field full"><label for="courtFacilities">Fasilitas</label><input id="courtFacilities" name="facilities" value="${escapeHtml(court?.facilities || "")}" maxlength="160" placeholder="Lantai, lampu, ruang ganti"></div>
    <div class="form-field"><label for="courtStatus">Status</label><select id="courtStatus" name="status">${["Tersedia", "Tidak aktif"].map(status => `<option${court?.status === status ? " selected" : ""}>${status}</option>`).join("")}</select></div></div>
    <div class="modal-actions"><button type="button" class="secondary-button" data-action="close-modal">Batal</button><button class="primary-button" type="submit">${editing ? "Simpan perubahan" : "Tambah lapangan"}</button></div></form>`, "DATA LAPANGAN");
}

function showCourtDetail(court) {
  const upcoming = state.data.reservations.filter(item => item.courtId === court.id && item.status !== "Ditolak").length;
  const canManageCourts = ["ADMIN", "MANAGER"].includes(state.user?.role);
  showModal(court.name, `<div class="modal-detail">
    <div class="detail-item"><span>Jenis olahraga</span><strong>${escapeHtml(court.sport)}</strong></div><div class="detail-item"><span>Lokasi</span><strong>${escapeHtml(court.location)}</strong></div>
    <div class="detail-item"><span>Tarif per jam</span><strong>${money(court.price)}</strong></div><div class="detail-item"><span>Status</span><strong>${statusBadge(court.status)}</strong></div>
    <div class="detail-item"><span>Fasilitas</span><strong>${escapeHtml(court.facilities)}</strong></div><div class="detail-item"><span>Total reservasi</span><strong>${upcoming}</strong></div>
    </div><div class="modal-actions"><button class="secondary-button" data-action="close-modal">Tutup</button>${canManageCourts ? `<button class="secondary-button" data-action="edit-from-detail" data-id="${escapeHtml(court.id)}">Edit</button>` : `<button class="primary-button" data-action="book-court" data-court-id="${escapeHtml(court.id)}">Buat reservasi</button>`}</div>`, "DETAIL FASILITAS");
}

function showReservationDetail(item) {
  const court = courtFor(item.courtId);
  showModal("Detail reservasi", `<div class="modal-detail">
    <div class="detail-item"><span>No. reservasi</span><strong>${escapeHtml(item.id)}</strong></div><div class="detail-item"><span>Status reservasi</span><strong>${statusBadge(item.status)}</strong></div>
    <div class="detail-item"><span>Nama penyewa</span><strong>${escapeHtml(item.name)}</strong></div><div class="detail-item"><span>WhatsApp</span><strong>${escapeHtml(item.whatsapp)}</strong></div>
    <div class="detail-item"><span>Lapangan</span><strong>${escapeHtml(court?.name || "Lapangan dihapus")}</strong></div><div class="detail-item"><span>Olahraga</span><strong>${escapeHtml(court?.sport || "—")}</strong></div>
    <div class="detail-item"><span>Tanggal & waktu</span><strong>${formatDate(item.date)} · ${escapeHtml(item.time)} (${Number(item.duration)} jam)</strong></div><div class="detail-item"><span>Total pembayaran</span><strong>${money(item.total)}</strong></div>
    <div class="detail-item"><span>Metode pembayaran</span><strong>${escapeHtml(item.method)}</strong></div><div class="detail-item"><span>Status pembayaran</span><strong>${statusBadge(item.paymentStatus)}</strong></div>
    <div class="detail-item"><span>Peralatan sewa</span><strong>${escapeHtml(item.equipmentText || "Tidak menyewa")}</strong></div><div class="detail-item"><span>Bukti pembayaran</span><strong>${item.hasProof ? `<a class="text-button" href="${escapeHtml(proofUrl(item.id))}" target="_blank" rel="noopener">Lihat bukti</a>` : "Belum diunggah"}</strong></div>
    <div class="detail-item"><span>Catatan</span><strong>${escapeHtml(item.notes || "—")}</strong></div></div>
    <div class="modal-actions"><button class="secondary-button" data-action="close-modal">Tutup</button>${item.status === "Menunggu" ? `<button class="small-button danger-button" data-action="reject" data-id="${escapeHtml(item.id)}">Tolak</button><button class="primary-button" data-action="approve" data-id="${escapeHtml(item.id)}">Setujui</button>` : ""}</div>`, "RESERVASI");
}

function openBooking(courtId = "", time = "", date = "") {
  state.bookingDraft = { courtId, time, date: date || state.scheduleDate };
  state.page = "reservations";
  state.search = "";
  document.getElementById("globalSearch").value = "";
  render();
}

async function updateReservationStatus(id, status) {
  const item = state.data.reservations.find(reservation => reservation.id === id);
  if (!item) return;
  if (status === "Disetujui" && hasConflict(item.courtId, item.date, item.time, item.duration, item.id)) {
    toast("Tidak dapat menyetujui: jadwal berbenturan dengan reservasi lain.", "error");
    return;
  }
  try {
    const result = await arenaApi("update_reservation_status", { id, status });
    state.data = result.data;
    modal.close();
    render();
    toast(status === "Disetujui" ? "Reservasi berhasil disetujui." : "Reservasi telah ditolak.");
  } catch (error) {
    console.error("ARENA RAKET: reservation status could not be saved.", error);
    toast(error.message || "Status reservasi gagal disimpan.", "error");
  }
}

async function cancelReservation(id) {
  if (!window.confirm("Batalkan reservasi ini? Pembatalan hanya diizinkan sebelum reservasi diproses.")) return;
  try {
    const result = await arenaApi("cancel_reservation", { id });
    state.data = result.data;
    render();
    toast("Reservasi berhasil dibatalkan.");
  } catch (error) {
    console.error("ARENA RAKET: reservation cancellation failed.", error);
    toast(error.message || "Reservasi gagal dibatalkan.", "error");
  }
}

function updateBookingSummary() {
  const form = document.getElementById("bookingForm");
  if (!form) return;
  const court = courtFor(form.elements.courtId.value);
  const date = form.elements.date.value;
  const time = form.elements.time.value;
  const duration = Number(form.elements.duration.value);
  const equipmentTotal = selectedEquipment().reduce((sum, item) => sum + item.rate * item.quantity, 0);
  const total = (court?.price || 0) * duration + equipmentTotal;
  const equipmentSummary = document.getElementById("summaryEquipment");
  if (equipmentSummary) equipmentSummary.textContent = money(equipmentTotal);
  document.getElementById("summaryCourt").textContent = court?.name || "Pilih lapangan";
  document.getElementById("summaryRate").textContent = `${money(court?.price || 0)} / jam`;
  document.getElementById("summaryDate").textContent = formatDate(date, { day: "numeric", month: "long", year: "numeric" });
  document.getElementById("summaryTime").textContent = `${time} · ${duration} jam`;
  document.getElementById("summaryTotal").textContent = money(total);
}

async function submitBooking(form) {
  const formData = new FormData(form);
  const courtId = String(formData.get("courtId"));
  const court = courtFor(courtId);
  const date = String(formData.get("date"));
  const time = String(formData.get("time"));
  const duration = Number(formData.get("duration"));
  if (!court || court.status !== "Tersedia") {
    toast("Lapangan tidak tersedia. Pilih lapangan lain.", "error");
    return;
  }
  if (date < localDateString() || hasConflict(courtId, date, time, duration)) {
    toast("Jadwal tersebut sudah dipesan atau tanggalnya sudah lewat.", "error");
    return;
  }
  try {
    const result = await arenaApi("create_reservation", {
      name: String(formData.get("name")).trim(),
      whatsapp: String(formData.get("whatsapp")).trim(),
      courtId,
      date,
      time,
      duration,
      players: Number(formData.get("players")) || 1,
      method: String(formData.get("method")),
      equipment: selectedEquipment().map(({ id, quantity }) => ({ id, quantity })),
      notes: String(formData.get("notes") || "").trim()
    });
    state.data = result.data;
    state.bookingDraft = null;
    render();
    toast("Reservasi dan pembayaran awal berhasil disimpan ke MySQL.");
  } catch (error) {
    console.error("ARENA RAKET: reservation could not be saved.", error);
    toast(error.message || "Reservasi gagal disimpan ke MySQL.", "error");
  }
}

function downloadCsv() {
  const rows = [["No. Reservasi", "Nama", "WhatsApp", "Lapangan", "Olahraga", "Tanggal", "Jam", "Durasi", "Total", "Metode", "Status Reservasi", "Status Pembayaran"]];
  for (const item of state.data.reservations) {
    const court = courtFor(item.courtId);
    rows.push([item.id, item.name, item.whatsapp, court?.name || "Lapangan dihapus", court?.sport || "", item.date, item.time, item.duration, item.total, item.method, item.status, item.paymentStatus]);
  }
  const csv = rows.map(row => row.map(value => `"${String(value ?? "").replaceAll('"', '""')}"`).join(",")).join("\r\n");
  const url = URL.createObjectURL(new Blob(["\ufeff", csv], { type: "text/csv;charset=utf-8" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = `arena-raket-laporan-${localDateString()}.csv`;
  link.click();
  URL.revokeObjectURL(url);
  toast("Laporan CSV berhasil diunduh.");
}

function closeSidebar() {
  document.getElementById("sidebar").classList.remove("open");
  document.getElementById("mobileOverlay").classList.remove("visible");
}

function navigate(page) {
  if (!NAV_ITEMS.some(([id]) => id === page)) return;
  state.page = page;
  state.bookingDraft = null;
  render();
}

function bindEvents() {
  const logout = async () => {
    try {
      await ensureArenaCsrfToken();
      const response = await fetch(new URL("arena_auth.php", arenaBaseUrl), {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": state.csrfToken },
        body: JSON.stringify({ action: "logout" })
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || "Anda gagal keluar.");
      window.location.replace(new URL("sportify/penyewaan.html", arenaBaseUrl));
    } catch (error) {
      console.error("ARENA RAKET: logout failed.", error);
      toast(error.message || "Anda gagal keluar. Silakan coba lagi.", "error");
    }
  };
  document.getElementById("logoutButton").addEventListener("click", logout);
  document.getElementById("topLogoutButton")?.addEventListener("click", logout);
  document.addEventListener("click", async event => {
    const pageButton = event.target.closest("[data-page]");
    if (pageButton) {
      event.preventDefault();
      navigate(pageButton.dataset.page);
      return;
    }
    const actionButton = event.target.closest("[data-action]");
    if (!actionButton) return;
    const { action, id } = actionButton.dataset;
    if (action === "add-court") showCourtForm();
    else if (action === "edit-court" || action === "edit-from-detail") {
      const court = courtFor(id);
      if (court) showCourtForm(court);
    } else if (action === "view-court") {
      const court = courtFor(id);
      if (court) showCourtDetail(court);
    } else if (action === "delete-court") {
      const court = courtFor(id);
      if (!court) return;
      if (state.data.reservations.some(item => item.courtId === id && item.status !== "Ditolak")) {
        toast("Lapangan masih memiliki reservasi aktif dan tidak dapat dihapus.", "error");
      } else if (window.confirm(`Hapus ${court.name}?`)) {
        try {
          const result = await arenaApi("delete_court", { id });
          state.data = result.data;
          render();
          toast("Lapangan berhasil dihapus dari MySQL.");
        } catch (error) {
          console.error("ARENA RAKET: court could not be deleted.", error);
          toast(error.message || "Lapangan gagal dihapus.", "error");
        }
      }
    } else if (action === "book-court") openBooking(actionButton.dataset.courtId);
    else if (action === "book-slot") openBooking(actionButton.dataset.courtId, actionButton.dataset.time, state.scheduleDate);
    else if (action === "new-booking") openBooking();
    else if (action === "approve") requestApproval(id);
    else if (action === "verify-approve") verifyAndApprove(id);
    else if (action === "reject") updateReservationStatus(id, "Ditolak");
    else if (action === "cancel-reservation") cancelReservation(id);
    else if (action === "check-in") progressReservation(id, "check_in");
    else if (action === "complete-reservation") progressReservation(id, "complete");
    else if (action === "upload-proof") showProofForm(id);
    else if (action === "view-reservation") {
      const reservation = state.data.reservations.find(item => item.id === id);
      if (reservation) showReservationDetail(reservation);
    } else if (action === "chart-period") {
      state.chartPeriod = actionButton.dataset.period;
      render();
    } else if (action === "mark-paid") {
      const reservation = state.data.reservations.find(item => item.id === id);
      if (reservation) {
        try {
          const result = await arenaApi("update_payment", { id, status: "Berhasil", method: reservation.method });
          state.data = result.data;
          render();
          toast("Status pembayaran berhasil disimpan ke MySQL.");
        } catch (error) {
          console.error("ARENA RAKET: payment status could not be saved.", error);
          toast(error.message || "Status pembayaran gagal disimpan.", "error");
        }
      }
    } else if (action === "export-csv") downloadCsv();
    else if (action === "close-modal") modal.close();
  });

  document.addEventListener("change", async event => {
    const target = event.target;
    if (target.id === "sportFilter") {
      state.sportFilter = target.value;
      render();
    } else if (target.id === "scheduleDate") {
      state.scheduleDate = target.value || localDateString();
      render();
    } else if (target.classList.contains("payment-status") || target.classList.contains("payment-method")) {
      const reservation = state.data.reservations.find(item => item.id === target.dataset.id);
      if (!reservation) return;
      const status = target.classList.contains("payment-status") ? target.value : reservation.paymentStatus;
      const method = target.classList.contains("payment-method") ? target.value : reservation.method;
      try {
        const result = await arenaApi("update_payment", { id: reservation.id, status, method });
        state.data = result.data;
        render();
        toast("Informasi pembayaran berhasil disimpan ke MySQL.");
      } catch (error) {
        console.error("ARENA RAKET: payment information could not be saved.", error);
        toast(error.message || "Informasi pembayaran gagal disimpan.", "error");
        render();
      }
    } else if (target.id === "bookingSport") {
      const courtSelect = document.getElementById("bookingCourt");
      const options = courtOptions(target.value, "");
      courtSelect.innerHTML = options;
      const equipmentList = document.getElementById("equipmentList");
      if (equipmentList) equipmentList.innerHTML = equipmentFields(target.value);
      updateBookingSummary();
    } else if (target.classList.contains("equipment-qty")) {
      updateBookingSummary();
    } else if (["bookingCourt", "bookingDate", "bookingTime", "bookingDuration"].includes(target.id)) {
      updateBookingSummary();
    }
  });

  document.addEventListener("input", event => {
    if (event.target.id === "globalSearch") {
      state.search = event.target.value;
      const active = document.activeElement;
      const start = event.target.selectionStart;
      const end = event.target.selectionEnd;
      render();
      const input = document.getElementById("globalSearch");
      input.focus();
      input.setSelectionRange(start, end);
    }
  });

  document.addEventListener("submit", async event => {
    if (event.target.id === "bookingForm") {
      event.preventDefault();
      submitBooking(event.target);
    } else if (event.target.id === "proofForm") {
      event.preventDefault();
      uploadProof(event.target);
    } else if (event.target.id === "courtForm") {
      event.preventDefault();
      const form = event.target;
      const values = new FormData(form);
      const id = form.dataset.id || `court-${Date.now()}`;
      const old = courtFor(id);
      const court = {
        name: String(values.get("name")).trim(), sport: String(values.get("sport")),
        location: `${String(values.get("area"))} · ${String(values.get("building") || "Gedung").trim()}`,
        facilities: String(values.get("facilities") || "Fasilitas standar").trim(),
        price: Number(values.get("price")), status: String(values.get("status"))
      };
      const [area, building] = court.location.split("·").map(part => part.trim());
      try {
        const result = await arenaApi("save_court", {
          id: old ? id : "",
          name: court.name,
          sport: court.sport,
          area,
          building,
          facilities: court.facilities,
          price: court.price,
          status: court.status
        });
        state.data = result.data;
        modal.close();
        render();
        toast(old ? "Informasi lapangan tersimpan di MySQL." : "Lapangan baru berhasil ditambahkan ke MySQL.");
      } catch (error) {
        console.error("ARENA RAKET: court could not be saved.", error);
        toast(error.message || "Data lapangan gagal disimpan.", "error");
      }
    } else if (event.target.id === "settingsForm") {
      event.preventDefault();
      const values = new FormData(event.target);
      state.settings = {
        name: String(values.get("name")).trim(),
        center: String(values.get("center")).trim(),
        whatsapp: String(values.get("whatsapp") || "").trim()
      };
      saveSettings();
      render();
      toast("Pengaturan berhasil disimpan.");
    }
  });

  document.addEventListener("reset", event => {
    if (event.target.id === "bookingForm") window.setTimeout(updateBookingSummary, 0);
  });

  document.getElementById("modalClose").addEventListener("click", () => modal.close());
  document.getElementById("menuToggle").addEventListener("click", () => {
    document.getElementById("sidebar").classList.toggle("open");
    document.getElementById("mobileOverlay").classList.toggle("visible");
  });
  document.getElementById("mobileOverlay").addEventListener("click", closeSidebar);
  document.getElementById("notificationButton").addEventListener("click", () => navigate("approvals"));
  document.addEventListener("keydown", event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
      event.preventDefault();
      document.getElementById("globalSearch").focus();
    }
    if (event.key === "Escape") closeSidebar();
  });
}

initialize();
