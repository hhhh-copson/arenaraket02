if (window.location.protocol === "file:") {
  window.location.replace("http://localhost/ARENA-RAKET/sportify/penyewaan.html");
}

const appBaseUrl = new URL("./", document.currentScript.src);
const authEndpoint = new URL("../arena_auth.php", appBaseUrl);
const loginForm = document.getElementById("loginForm");
const registerForm = document.getElementById("registerForm");
const passwordInput = document.getElementById("password");
const emailInput = document.getElementById("email");
const rememberEmail = document.getElementById("rememberEmail");
const submitButton = document.getElementById("submitButton");
const registerButton = document.getElementById("registerButton");
const loginMessage = document.getElementById("formMessage");
const registerMessage = document.getElementById("registerMessage");
const loginTitle = document.getElementById("loginTitle");
const formEyebrow = document.getElementById("formEyebrow");
const formDescription = document.getElementById("formDescription");
const loginModeSwitch = document.getElementById("loginModeSwitch");
const registerModeSwitch = document.getElementById("registerModeSwitch");
let csrfToken = "";

document.getElementById("year").textContent = new Date().getFullYear();

function showMessage(element, text, isError) {
  element.textContent = text;
  element.classList.toggle("error", isError);
}

async function postAuthRequest(payload, csrf = "") {
  const headers = { "Content-Type": "application/json" };
  if (csrf) headers["X-CSRF-Token"] = csrf;

  let response;
  try {
    response = await fetch(authEndpoint, {
      method: "POST",
      credentials: "same-origin",
      headers,
      body: JSON.stringify(payload)
    });
  } catch (error) {
    console.error("ARENA RAKET: authentication server could not be reached.", error);
    throw new Error("Tidak dapat terhubung ke server. Buka halaman melalui localhost dan pastikan Apache aktif.");
  }

  let result;
  try {
    result = await response.json();
  } catch (error) {
    console.error("ARENA RAKET: authentication server returned an invalid response.", error);
    throw new Error("Respons server tidak valid. Pastikan PHP berjalan di Apache.");
  }

  if (!response.ok || !result.ok) {
    throw new Error(result.message || "Permintaan gagal diproses.");
  }
  return result;
}

async function authRequest(action, data = {}) {
  if (action !== "csrf" && !csrfToken) {
    const csrfResponse = await postAuthRequest({ action: "csrf" });
    csrfToken = csrfResponse.csrfToken;
  }

  return postAuthRequest({ ...data, action }, action === "csrf" ? "" : csrfToken);
}

function clearMessages() {
  showMessage(loginMessage, "", false);
  showMessage(registerMessage, "", false);
}

function showLogin() {
  registerForm.hidden = true;
  loginForm.hidden = false;
  registerModeSwitch.hidden = true;
  loginModeSwitch.hidden = false;
  formEyebrow.textContent = "SELAMAT DATANG KEMBALI";
  loginTitle.textContent = "Masuk ke akun Anda";
  formDescription.textContent = "Masukkan email atau username dan kata sandi untuk melanjutkan.";
  clearMessages();
  emailInput.focus();
}

function showRegister() {
  loginForm.hidden = true;
  registerForm.hidden = false;
  loginModeSwitch.hidden = true;
  registerModeSwitch.hidden = false;
  formEyebrow.textContent = "MULAI BERMAIN";
  loginTitle.textContent = "Buat akun baru";
  formDescription.textContent = "Buat akun Pengguna untuk mulai memesan lapangan ARENA RAKET.";
  clearMessages();
  document.getElementById("registerName").focus();
}

document.getElementById("showRegister").addEventListener("click", showRegister);
document.getElementById("showLogin").addEventListener("click", showLogin);

try {
  const savedIdentifier = localStorage.getItem("arena-raket-remembered-email");
  if (savedIdentifier) {
    emailInput.value = savedIdentifier;
    rememberEmail.checked = true;
  }
} catch (error) {
  console.warn("ARENA RAKET: remembered email could not be loaded.", error);
}

document.getElementById("togglePassword").addEventListener("click", event => {
  const showing = passwordInput.type === "text";
  passwordInput.type = showing ? "password" : "text";
  event.currentTarget.setAttribute("aria-label", showing ? "Tampilkan kata sandi" : "Sembunyikan kata sandi");
});

registerForm.addEventListener("submit", async event => {
  event.preventDefault();
  if (!registerForm.reportValidity()) return;

  const name = document.getElementById("registerName").value.trim();
  const username = document.getElementById("registerUsername").value.trim().toLowerCase();
  const email = document.getElementById("registerEmail").value.trim().toLowerCase();
  const phone = document.getElementById("registerPhone").value.trim();
  const password = document.getElementById("registerPassword").value;
  const confirmPassword = document.getElementById("confirmPassword").value;

  if (!name) {
    showMessage(registerMessage, "Masukkan nama lengkap Anda.", true);
    return;
  }
  if (password !== confirmPassword) {
    showMessage(registerMessage, "Konfirmasi kata sandi tidak sama.", true);
    return;
  }

  registerButton.disabled = true;
  registerButton.textContent = "Membuat akun…";
  showMessage(registerMessage, "", false);
  try {
    await authRequest("register", { name, username, email, phone, password });
    emailInput.value = email;
    document.getElementById("registerPassword").value = "";
    document.getElementById("confirmPassword").value = "";
    registerForm.reset();
    showLogin();
    showMessage(loginMessage, "Akun berhasil dibuat. Silakan masuk dengan akun baru Anda.", false);
  } catch (error) {
    console.error("ARENA RAKET: account could not be created.", error);
    showMessage(registerMessage, error.message || "Akun gagal dibuat. Silakan coba lagi.", true);
  } finally {
    registerButton.disabled = false;
    registerButton.innerHTML = "Daftar Sekarang <span>→</span>";
  }
});

loginForm.addEventListener("submit", async event => {
  event.preventDefault();
  if (!loginForm.reportValidity()) return;

  const identifier = emailInput.value.trim();
  const password = passwordInput.value;
  submitButton.disabled = true;
  submitButton.textContent = "Memeriksa akun…";
  showMessage(loginMessage, "", false);

  try {
    const result = await authRequest("login", { identifier, password });
    if (rememberEmail.checked) {
      try {
        localStorage.setItem("arena-raket-remembered-email", identifier);
      } catch (error) {
        console.error("ARENA RAKET: remembered email could not be saved.", error);
      }
    } else {
      try {
        localStorage.removeItem("arena-raket-remembered-email");
      } catch (error) {
        console.error("ARENA RAKET: remembered email could not be removed.", error);
      }
    }

    showMessage(loginMessage, "Berhasil masuk. Membuka dashboard…", false);
    window.setTimeout(() => {
      window.location.href = result.redirect;
    }, 350);
  } catch (error) {
    console.error("ARENA RAKET: account could not be verified.", error);
    showMessage(loginMessage, error.message || "Email atau kata sandi salah.", true);
  } finally {
    submitButton.disabled = false;
    submitButton.innerHTML = "Masuk ke Dashboard <span>→</span>";
  }
});

// Jika sesi masih aktif, beri pilihan lanjut atau ganti akun.
async function checkActiveSession() {
  const box = document.getElementById("sessionBox");
  try {
    const { user, redirect } = await authRequest("session");
    document.getElementById("sessionText").textContent = `Kamu masih masuk sebagai ${user.name} (${user.email}).`;
    document.getElementById("continueButton").href = redirect;
    box.hidden = false;
  } catch (error) {
    box.hidden = true; // belum login: tampilkan form biasa
  }
}

document.getElementById("switchAccount").addEventListener("click", async () => {
  try {
    await authRequest("logout");
    csrfToken = "";
    document.getElementById("sessionBox").hidden = true;
    emailInput.value = "";
    passwordInput.value = "";
    showMessage(loginMessage, "Sudah keluar. Silakan masuk dengan akun lain.", false);
    emailInput.focus();
  } catch (error) {
    showMessage(loginMessage, error.message, true);
  }
});

window.addEventListener("pageshow", checkActiveSession);
