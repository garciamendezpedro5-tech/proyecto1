// Estado compartido de la página.
let mascotas = [];
const $ = (id) => document.getElementById(id);
const favoritos = new Set();
const API_BASE_URL = location.hostname === "garciamendezpedro5-tech.github.io"
  ? "https://mascotasenadopcion.page.gd/api"
  : "api";
let mascotaElegida;
let seguimientoSolicitudes;

function urlApi(url) {
  return `${API_BASE_URL}/${url.replace(/^api\//, "")}`;
}

// Protege el contenido dinámico antes de insertarlo en el HTML.
function escaparHtml(valor) {
  return String(valor ?? "").replace(/[&<>"']/g, (caracter) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  })[caracter]);
}

// Envía una petición y convierte errores del servidor en mensajes legibles.
async function solicitarApi(url, opciones = {}, mensajeError = "No se pudo completar la operación.") {
  const headers = { ...(opciones.headers || {}) };
  const token = sessionStorage.getItem("adopta-token");
  if (token) headers.Authorization = `Bearer ${token}`;

  const respuesta = await fetch(urlApi(url), {
    ...opciones,
    headers,
    credentials: "omit",
    cache: "no-store"
  }).catch(() => {
    throw new Error("No se pudo conectar con el servicio de adopciones. Verifica que el alojamiento esté activo.");
  });
  const datos = await respuesta.json().catch(() => {
    throw new Error("El servicio de adopciones no devolvió una respuesta válida. Verifica el alojamiento PHP y la conexión a la base de datos.");
  });
  if (!respuesta.ok) throw new Error(datos.error || mensajeError);
  return datos;
}

// Catálogo de mascotas.
function tarjetaMascota(mascota) {
  const id = Number(mascota.id);
  const favorita = favoritos.has(id);
  const adoptada = mascota.estado === "Adoptada";
  const foto = String(mascota.foto || "").startsWith("photo-")
    ? `https://images.unsplash.com/${mascota.foto}?auto=format&fit=crop&w=600&q=80`
    : mascota.foto;
  return `<article class="pet-card"><div class="pet-image">
    <img src="${escaparHtml(foto)}" alt="${escaparHtml(mascota.nombre)}" loading="lazy">
    ${adoptada ? '<span class="pet-tag adopted-tag">Esta mascota ya fue adoptada</span>' : ""}
    <button class="favorite ${favorita ? "active" : ""}" type="button" data-favorito="${id}" aria-label="${favorita ? "Quitar de favoritos" : "Agregar a favoritos"}" aria-pressed="${favorita}">${favorita ? "♥" : "♡"}</button>
  </div><div class="pet-info"><h3>${escaparHtml(mascota.nombre)}</h3><div class="breed">${escaparHtml(mascota.raza)}</div>
    <div class="pet-meta">${escaparHtml(mascota.especie)} · ${escaparHtml(mascota.edad)}</div>
    <button class="adopt-btn" type="button" data-adoptar="${id}" ${adoptada ? "disabled" : ""}>${adoptada ? "Ya fue adoptada" : `Conocer a ${escaparHtml(mascota.nombre)}`}</button>
  </div></article>`;
}

function mostrarMascotas() {
  const texto = $("searchInput").value.toLowerCase();
  const especie = $("speciesFilter").value;
  const edad = $("ageFilter").value;
  const resultados = mascotas.filter((m) =>
    (m.nombre.toLowerCase().includes(texto) || m.raza.toLowerCase().includes(texto)) &&
    (!especie || m.especie === especie) && (!edad || m.edad === edad));

  $("resultCount").textContent = `Mostrando ${resultados.length} de ${mascotas.length} patitas`;
  $("petGrid").innerHTML = resultados.length
    ? resultados.map(tarjetaMascota).join("")
    : "<p>No encontramos mascotas con esos filtros.</p>";
  mostrarFavoritos();
}

function mostrarFavoritos() {
  const seleccionadas = mascotas.filter((mascota) => favoritos.has(Number(mascota.id)));
  $("favoritesButton").textContent = `Mis favoritos${seleccionadas.length ? ` (${seleccionadas.length})` : ""}`;
  $("favoritesGrid").innerHTML = seleccionadas.length
    ? seleccionadas.map(tarjetaMascota).join("")
    : '<p class="application-empty">Todavía no has marcado mascotas como favoritos.</p>';
}

// Abre y cierra las ventanas emergentes.
function abrirModal(id) { $(id).classList.add("open"); }
function cerrarModales() {
  document.querySelectorAll(".modal-backdrop.open").forEach((modal) => modal.classList.remove("open"));
}

// Sesión y favoritos guardados en el navegador.
function usuarioActual() {
  try {
    return JSON.parse(sessionStorage.getItem("usuario") || "null");
  } catch (error) {
    console.error(error);
    sessionStorage.removeItem("usuario");
    return null;
  }
}

function llaveFavoritos(usuario) {
  return usuario ? `adopta-favoritos-${usuario.id}` : "adopta-favoritos-anonimo";
}

function leerFavoritos(llave) {
  try {
    const guardados = JSON.parse(localStorage.getItem(llave) || "[]");
    return Array.isArray(guardados) ? guardados.map(Number).filter(Number.isFinite) : [];
  } catch (error) {
    console.error(error);
    return [];
  }
}

function guardarFavoritos() {
  try {
    localStorage.setItem(llaveFavoritos(usuarioActual()), JSON.stringify([...favoritos]));
  } catch (error) {
    console.error(error);
  }
}

function cargarFavoritos(importarAnonimos = false) {
  const usuario = usuarioActual();
  const guardados = new Set(leerFavoritos(llaveFavoritos(usuario)));
  if (usuario && importarAnonimos) {
    leerFavoritos(llaveFavoritos(null)).forEach((id) => guardados.add(id));
    try {
      localStorage.removeItem(llaveFavoritos(null));
    } catch (error) {
      console.error(error);
    }
  }
  favoritos.clear();
  guardados.forEach((id) => favoritos.add(id));
  guardarFavoritos();
  mostrarFavoritos();
}

function actualizarSesion() {
  const usuario = usuarioActual();
  $("loginButton").textContent = usuario ? `Hola, ${usuario.nombre} · Salir` : "Iniciar sesión";
  $("myApplicationsButton").hidden = !usuario;
}

// Acciones para iniciar y cerrar sesión.
$("loginButton").addEventListener("click", () => {
  if (usuarioActual()) {
    sessionStorage.removeItem("usuario");
    clearInterval(seguimientoSolicitudes);
    $("userApplications").hidden = true;
    solicitarApi("api/usuarios.php?action=logout", { method: "POST" }).catch(console.error);
    sessionStorage.removeItem("adopta-token");
    cargarFavoritos();
    mostrarMascotas();
    actualizarSesion();
  } else abrirModal("loginModal");
});

// Cambia entre los formularios de inicio de sesión y registro.
function mostrarFormularioAuth(tipo) {
  const vistas = {
    login: {
      titulo: "Inicia sesión",
      descripcion: "Entra para consultar el estado de tus solicitudes y guardar tus favoritos."
    },
    registro: {
      titulo: "Crea tu cuenta",
      descripcion: "Regístrate para enviar solicitudes de adopción y dar seguimiento a tus mascotas favoritas."
    }
  };
  $("authTitle").textContent = vistas[tipo].titulo;
  $("authDescription").textContent = vistas[tipo].descripcion;
  $("authMessage").hidden = true;
  $("authMessage").textContent = "";
  $("loginForm").hidden = tipo !== "login";
  $("registerForm").hidden = tipo !== "registro";
}

$("authToRegister").addEventListener("click", () => mostrarFormularioAuth("registro"));
$("authToLoginFromRegister").addEventListener("click", () => mostrarFormularioAuth("login"));

async function enviarFormularioUsuario(evento, accion, cuerpo) {
  evento.preventDefault();
  const boton = evento.target.querySelector('button[type="submit"]');
  boton.disabled = true;
  try {
    const datos = await solicitarApi(`api/usuarios.php?action=${accion}`, {
      method: "POST",
      credentials: "same-origin",
      cache: "no-store",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(cuerpo)
    });

    if (!datos.usuario || typeof datos.token !== "string") {
      throw new Error("El servicio no devolvió los datos de acceso.");
    }
    sessionStorage.setItem("adopta-token", datos.token);
    sessionStorage.setItem("usuario", JSON.stringify(datos.usuario));
    cargarFavoritos(true);
    actualizarSesion();
    mostrarMascotas();
    cerrarModales();
    evento.target.reset();
    iniciarSeguimientoSolicitudes();
  } catch (error) {
    $("authMessage").textContent = error.message;
    $("authMessage").hidden = false;
  } finally {
    boton.disabled = false;
  }
}

// Envío de formularios de acceso y registro.
$("loginForm").addEventListener("submit", (evento) => enviarFormularioUsuario(
  evento,
  "login",
  {
    correo: $("loginEmail").value.trim(),
    contrasena: $("loginPassword").value
  }
));

$("registerForm").addEventListener("submit", (evento) => {
  if ($("registerPassword").value !== $("registerPasswordConfirm").value) {
    evento.preventDefault();
    $("authMessage").textContent = "Las contraseñas no coinciden.";
    $("authMessage").hidden = false;
    return;
  }
  enviarFormularioUsuario(evento, "registro", {
    nombre: $("registerName").value.trim(),
    correo: $("registerEmail").value.trim(),
    contrasena: $("registerPassword").value
  });
});

// Interacciones del catálogo y controles de las ventanas.
document.addEventListener("click", (evento) => {
  const favorito = evento.target.closest("[data-favorito]");
  if (favorito) {
    const id = Number(favorito.dataset.favorito);
    favoritos.has(id) ? favoritos.delete(id) : favoritos.add(id);
    guardarFavoritos();
    mostrarMascotas();
  }

  const adoptar = evento.target.closest("[data-adoptar]");
  if (adoptar) {
    if (!usuarioActual()) return abrirModal("loginModal");
    mascotaElegida = mascotas.find((mascota) => Number(mascota.id) === Number(adoptar.dataset.adoptar));
    if (!mascotaElegida || mascotaElegida.estado === "Adoptada") return;
    $("adoptionTitle").textContent = `Solicitud para ${mascotaElegida.nombre}`;
    abrirModal("adoptionModal");
  }
  if (evento.target.closest("[data-close]")) cerrarModales();
});

document.querySelectorAll(".modal-backdrop").forEach((fondo) =>
  fondo.addEventListener("click", (evento) => {
    if (evento.target === fondo) cerrarModales();
  }));

document.addEventListener("keydown", (evento) => {
  if (evento.key === "Escape") cerrarModales();
});

function mostrarAviso(mensaje) {
  $("toast").textContent = mensaje;
  $("toast").classList.add("show");
  setTimeout(() => $("toast").classList.remove("show"), 3500);
}

// Consulta estados y muestra avisos de las solicitudes del usuario.
async function cargarSolicitudesUsuario(notificar = true, expandir = false) {
  const usuario = usuarioActual();
  if (!usuario) return;
  const datos = await solicitarApi(
    "api/solicitudes.php",
    {},
    "No se pudieron consultar tus solicitudes."
  );

  const solicitudes = datos.solicitudes || [];
  const llave = `adopta-estados-${usuario.id}`;
  let anteriores = {};
  try {
    anteriores = JSON.parse(localStorage.getItem(llave) || "{}");
  } catch (error) {
    console.error(error);
  }

  const novedades = solicitudes.filter((solicitud) =>
    solicitud.estado !== "Pendiente" && anteriores[solicitud.id] !== solicitud.estado
  );
  const aprobadas = novedades.filter((solicitud) => solicitud.estado === "Aceptada");
  if (notificar && aprobadas.length) {
    mostrarAviso(`¡Tu adopción de ${aprobadas.map((solicitud) => solicitud.mascota).join(", ")} fue aprobada!`);
  } else if (notificar && novedades.length) {
    mostrarAviso(`Tienes una actualización en tu solicitud para ${novedades[0].mascota}.`);
  }

  const estados = {};
  solicitudes.forEach((solicitud) => { estados[solicitud.id] = solicitud.estado; });
  try {
    localStorage.setItem(llave, JSON.stringify(estados));
  } catch (error) {
    console.error(error);
  }

  const aprobadasTotal = solicitudes.filter((solicitud) => solicitud.estado === "Aceptada").length;
  const rechazadasTotal = solicitudes.filter((solicitud) => solicitud.estado === "Rechazada").length;
  const pendientesTotal = solicitudes.filter((solicitud) => solicitud.estado === "Pendiente").length;
  const actualizacionesTotal = aprobadasTotal + rechazadasTotal;
  $("myApplicationsButton").textContent = actualizacionesTotal
    ? `Mis solicitudes · ${actualizacionesTotal} actualización${actualizacionesTotal === 1 ? "" : "es"}`
    : `Mis solicitudes${pendientesTotal ? ` (${pendientesTotal} pendiente${pendientesTotal === 1 ? "" : "s"})` : ""}`;
  $("userNotification").hidden = actualizacionesTotal === 0;
  const detalleActualizaciones = [];
  if (aprobadasTotal) detalleActualizaciones.push(`${aprobadasTotal} aprobada${aprobadasTotal === 1 ? "" : "s"}`);
  if (rechazadasTotal) detalleActualizaciones.push(`${rechazadasTotal} rechazada${rechazadasTotal === 1 ? "" : "s"}`);
  $("userNotification").textContent = actualizacionesTotal
    ? `Tienes actualizaciones en tus solicitudes: ${detalleActualizaciones.join(" y ")}. Consulta el estado de cada una abajo.`
    : "";
  $("myApplications").innerHTML = solicitudes.length
    ? solicitudes.map((solicitud) => {
      const estado = escaparHtml(solicitud.estado);
      const clase = solicitud.estado === "Aceptada" ? "accepted" : solicitud.estado === "Rechazada" ? "rejected" : "pending";
      const detalle = solicitud.estado === "Aceptada"
        ? "¡La adopción fue aprobada! El administrador se pondrá en contacto contigo."
        : solicitud.estado === "Rechazada"
          ? "Esta solicitud no fue aprobada. Puedes conocer a otras mascotas disponibles."
          : "Tu solicitud está pendiente de revisión.";
      return `<article class="application-card">
        <h3>${escaparHtml(solicitud.mascota)}</h3>
        <p>${escaparHtml(solicitud.especie)} · ${escaparHtml(detalle)}</p>
        <span class="status-badge ${clase}">${estado}</span>
      </article>`;
    }).join("")
    : '<p class="application-empty">Todavía no has enviado solicitudes de adopción.</p>';

  const mostrarSeccion =
    (expandir && (actualizacionesTotal || solicitudes.length)) ||
    (notificar && novedades.length);
  if (mostrarSeccion) {
    $("userApplications").hidden = false;
    if (actualizacionesTotal || (notificar && novedades.length)) {
      $("userApplications").scrollIntoView({ behavior: "smooth", block: "start" });
    }
  }
}

function iniciarSeguimientoSolicitudes() {
  clearInterval(seguimientoSolicitudes);
  cargarSolicitudesUsuario(true, true).catch((error) => mostrarAviso(error.message));
  seguimientoSolicitudes = setInterval(() => {
    cargarSolicitudesUsuario().catch((error) => console.error(error));
  }, 20000);
}

// Sincroniza el estado de la sesión con el servidor.
async function sincronizarSesionUsuario() {
  try {
    const datos = await solicitarApi("api/usuarios.php?action=sesion", {
      method: "GET"
    });
    if (datos.usuario) {
      sessionStorage.setItem("usuario", JSON.stringify(datos.usuario));
      actualizarSesion();
      iniciarSeguimientoSolicitudes();
    } else {
      sessionStorage.removeItem("usuario");
      clearInterval(seguimientoSolicitudes);
      $("userApplications").hidden = true;
      actualizarSesion();
    }
  } catch (error) {
    console.error("No se pudo sincronizar la sesión del usuario:", error);
    actualizarSesion();
  }
}

$("favoritesButton").addEventListener("click", () => {
  const seccion = $("favoritesSection");
  seccion.hidden = !seccion.hidden;
  if (!seccion.hidden) {
    mostrarFavoritos();
    seccion.scrollIntoView({ behavior: "smooth", block: "start" });
  }
});

// Muestra el historial de solicitudes del usuario.
$("myApplicationsButton").addEventListener("click", () => {
  const seccion = $("userApplications");
  seccion.hidden = !seccion.hidden;
  if (!seccion.hidden) {
    cargarSolicitudesUsuario().catch((error) => mostrarAviso(error.message));
    seccion.scrollIntoView({ behavior: "smooth", block: "start" });
  }
});

// Envía una solicitud de adopción.
$("adoptionForm").addEventListener("submit", async (evento) => {
  evento.preventDefault();
  const boton = evento.target.querySelector('button[type="submit"]');
  boton.disabled = true;
  try {
    await solicitarApi("api/solicitudes.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        mascotaId: mascotaElegida.id,
        telefono: $("phone").value.trim(),
        motivacion: $("motivation").value.trim()
      })
    }, "No se pudo enviar la solicitud.");
    cerrarModales();
    evento.target.reset();
    mostrarAviso(`Solicitud enviada para ${mascotaElegida.nombre}`);
    await cargarSolicitudesUsuario(false);
  } catch (error) {
    mostrarAviso(error.message);
  } finally {
    boton.disabled = false;
  }
});

$("clearFilters").addEventListener("click", () => {
  $("searchInput").value = $("speciesFilter").value = $("ageFilter").value = "";
  mostrarMascotas();
});

// Filtros y carga de datos del catálogo.
["searchInput", "speciesFilter", "ageFilter"].forEach((id) =>
  $(id).addEventListener(id === "searchInput" ? "input" : "change", mostrarMascotas));

async function cargarCatalogo() {
  mascotas = await solicitarApi("api/mascotas.php", {}, "Error al cargar las mascotas.");
  const idsCatalogo = new Set(mascotas.map((mascota) => Number(mascota.id)));
  let cambioFavoritos = false;
  for (const id of favoritos) {
    if (!idsCatalogo.has(id)) {
      favoritos.delete(id);
      cambioFavoritos = true;
    }
  }
  if (cambioFavoritos) guardarFavoritos();
  mostrarMascotas();
}

// Inicialización
actualizarSesion();
cargarFavoritos();
if (usuarioActual()) iniciarSeguimientoSolicitudes();
sincronizarSesionUsuario();
cargarCatalogo().catch((error) => {
  console.error(error);
  $("petGrid").textContent = "No se pudieron cargar las mascotas.";
});
setInterval(() => {
  if (document.visibilityState === "visible") cargarCatalogo().catch(console.error);
}, 30000);
