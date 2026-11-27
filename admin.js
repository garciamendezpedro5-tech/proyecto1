const admin$ = (id) => document.getElementById(id);
let csrfToken = "";
let toastTimer;
let resumenActual;

// Utilidades para mostrar texto seguro, avisos y errores del servidor.
function escapar(valor) {
  return String(valor ?? "").replace(/[&<>"']/g, (caracter) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  })[caracter]);
}

function mostrarToast(mensaje) {
  const toast = admin$("adminToast");
  toast.textContent = mensaje;
  toast.classList.add("show");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove("show"), 3500);
}

async function solicitar(url, opciones) {
  const respuesta = await fetch(url, opciones);
  const datos = await respuesta.json();
  if (!respuesta.ok) throw new Error(datos.error || "No se pudo completar la operación.");
  return datos;
}

function enviarJson(url, datos) {
  return solicitar(url, {
    method: "POST",
    headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
    body: JSON.stringify(datos)
  });
}

function pintarFilas(id, elementos, columnas, mensajeVacio, crearFila) {
  admin$(id).innerHTML = elementos.length
    ? elementos.map(crearFila).join("")
    : `<tr><td class="table-empty" colspan="${columnas}">${mensajeVacio}</td></tr>`;
}

function mensaje(elemento, texto) {
  elemento.textContent = texto;
  elemento.hidden = !texto;
}

function mostrarEstadoSesion(autenticado, nombre) {
  admin$("adminLogin").hidden = autenticado;
  admin$("adminDashboard").hidden = !autenticado;
  admin$("logoutAdmin").hidden = !autenticado;
  if (autenticado) admin$("adminName").textContent = nombre;
}

function limpiarAccesoAdmin() {
  admin$("adminLoginForm").reset();
  admin$("adminUsername").value = "";
  admin$("adminPassword").value = "";
}

// Carga los datos del panel y dibuja estadísticas y tablas.
async function cargarResumen() {
  const resumen = await solicitar("api/administracion.php?action=resumen");
  resumenActual = resumen;
  const pendientes = resumen.solicitudes.filter((solicitud) => solicitud.estado === "Pendiente").length;
  const publicadas = resumen.mascotas.filter((mascota) => mascota.estado !== "Retirada").length;
  const estadisticas = [
    ["👥", resumen.usuarios.length, "Usuarios registrados"],
    ["📋", resumen.solicitudes.length, "Solicitudes recibidas"],
    ["⏳", pendientes, "Pendientes por revisar"],
    ["🐾", publicadas, "Mascotas en catálogo"]
  ];
  admin$("adminStats").innerHTML = estadisticas.map(([icono, total, titulo]) => `
    <article class="admin-stat"><span>${icono}</span><div><strong>${total}</strong><small>${titulo}</small></div></article>
  `).join("");

  pintarFilas("requestsTable", resumen.solicitudes, 5, "Todavía no hay solicitudes de adopción.", (solicitud) => `<tr>
    <td><strong>${escapar(solicitud.usuario)}</strong><small>${escapar(solicitud.correo)}</small></td>
    <td>${escapar(solicitud.mascota)}<small>${escapar(solicitud.especie)}</small></td>
    <td><a href="tel:${escapar(solicitud.telefono)}">${escapar(solicitud.telefono)}</a></td>
    <td class="motivation-cell">${escapar(solicitud.motivacion)}</td>
    <td>${solicitud.estado === "Pendiente"
      ? `<span class="status-badge pending">Pendiente</span><div class="request-actions">
          <button class="btn btn-primary btn-small" type="button" data-request="${Number(solicitud.id)}" data-status="Aceptada">Aceptar</button>
          <button class="btn btn-danger btn-small" type="button" data-request="${Number(solicitud.id)}" data-status="Rechazada">Rechazar</button>
        </div>`
      : `<span class="status-badge ${solicitud.estado === "Aceptada" ? "accepted" : "rejected"}">${escapar(solicitud.estado)}</span>`}
    </td>
  </tr>`);

  pintarFilas("usersTable", resumen.usuarios, 3, "Todavía no hay usuarios registrados.", (usuario) => `<tr>
    <td><strong>${escapar(usuario.nombre)}</strong></td>
    <td><a href="mailto:${escapar(usuario.correo)}">${escapar(usuario.correo)}</a></td>
    <td>#${Number(usuario.id)}</td>
  </tr>`);

  pintarFilas("petsTable", resumen.mascotas, 6, "Todavía no hay mascotas registradas.", (mascota) => `<tr>
    <td><strong>${escapar(mascota.nombre)}</strong></td><td>${escapar(mascota.especie)}</td>
    <td>${escapar(mascota.raza)}</td><td>${escapar(mascota.edad)}</td>
    <td><span class="status-badge ${mascota.estado === "Adoptada" ? "accepted" : mascota.estado === "Retirada" ? "rejected" : "pending"}">${escapar(mascota.estado || "Disponible")}</span></td>
    <td class="pet-row-actions">
      <button class="btn btn-light btn-small" type="button" data-edit-pet="${Number(mascota.id)}">Editar</button>
      ${mascota.estado === "Adoptada" || mascota.estado === "Retirada" ? "" : `<button class="btn btn-danger btn-small" type="button" data-delete-pet="${Number(mascota.id)}">Eliminar</button>`}
    </td>
  </tr>`);
}

// Inicio y cierre de sesión del administrador.
admin$("adminLoginForm").addEventListener("submit", async (evento) => {
  evento.preventDefault();
  const boton = evento.target.querySelector('button[type="submit"]');
  boton.disabled = true;
  mensaje(admin$("loginMessage"), "");
  try {
    const datos = await solicitar("api/administracion.php?action=login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        usuario: admin$("adminUsername").value.trim(),
        contrasena: admin$("adminPassword").value
      })
    });
    csrfToken = datos.csrf;
    mostrarEstadoSesion(true, datos.nombre);
    limpiarAccesoAdmin();
    await cargarResumen();
  } catch (error) {
    mensaje(admin$("loginMessage"), error.message);
  } finally {
    boton.disabled = false;
  }
});

admin$("logoutAdmin").addEventListener("click", async () => {
  try {
    await solicitar("api/administracion.php?action=salir", {
      method: "POST",
      headers: { "X-CSRF-Token": csrfToken }
    });
    csrfToken = "";
    mostrarEstadoSesion(false);
    limpiarAccesoAdmin();
    mensaje(admin$("dashboardMessage"), "");
  } catch (error) {
    mostrarToast(error.message);
  }
});

// Cambia entre las secciones del panel.
document.querySelectorAll(".admin-tab").forEach((boton) => {
  boton.addEventListener("click", () => {
    document.querySelectorAll(".admin-tab").forEach((tab) => tab.classList.toggle("active", tab === boton));
    document.querySelectorAll(".admin-panel").forEach((panel) => {
      panel.hidden = panel.id !== `panel-${boton.dataset.tab}`;
    });
  });
});

// Acepta o rechaza solicitudes pendientes.
admin$("requestsTable").addEventListener("click", async (evento) => {
  const boton = evento.target.closest("[data-request]");
  if (!boton) return;
  boton.disabled = true;
  try {
    await enviarJson("api/administracion.php?action=estado-solicitud", {
      solicitudId: Number(boton.dataset.request),
      estado: boton.dataset.status
    });
    await cargarResumen();
    mostrarToast(`Solicitud ${boton.dataset.status.toLowerCase()}.`);
  } catch (error) {
    mostrarToast(error.message);
    boton.disabled = false;
  }
});

// Limpia el formulario y administra las mascotas.
function cancelarEdicionMascota() {
  admin$("newPetForm").reset();
  admin$("petId").value = "";
  admin$("petFormTitle").textContent = "Agregar mascota";
  admin$("savePetButton").textContent = "Agregar mascota";
  admin$("cancelPetEdit").hidden = true;
}

admin$("petsTable").addEventListener("click", async (evento) => {
  const editar = evento.target.closest("[data-edit-pet]");
  if (editar) {
    const mascota = resumenActual.mascotas.find((item) => Number(item.id) === Number(editar.dataset.editPet));
    if (!mascota) return;
    admin$("petId").value = mascota.id;
    admin$("petName").value = mascota.nombre;
    admin$("petSpecies").value = mascota.especie;
    admin$("petBreed").value = mascota.raza;
    admin$("petAge").value = mascota.edad;
    admin$("petPhoto").value = mascota.foto;
    admin$("petFormTitle").textContent = `Editar a ${mascota.nombre}`;
    admin$("savePetButton").textContent = "Guardar cambios";
    admin$("cancelPetEdit").hidden = false;
    admin$("newPetForm").scrollIntoView({ behavior: "smooth", block: "center" });
    return;
  }

  const eliminar = evento.target.closest("[data-delete-pet]");
  if (!eliminar) return;
  if (!confirm("¿Eliminar esta mascota del catálogo? Si ya tiene solicitudes, se retirará para conservar ese historial.")) return;
  eliminar.disabled = true;
  try {
    const datos = await enviarJson("api/administracion.php?action=eliminar-mascota", {
      mascotaId: Number(eliminar.dataset.deletePet)
    });
    await cargarResumen();
    mostrarToast(datos.retirada
      ? "Mascota retirada del catálogo; se conservó el historial de solicitudes."
      : "Mascota eliminada.");
  } catch (error) {
    mostrarToast(error.message);
    eliminar.disabled = false;
  }
});

admin$("cancelPetEdit").addEventListener("click", cancelarEdicionMascota);

admin$("newPetForm").addEventListener("submit", async (evento) => {
  evento.preventDefault();
  const boton = evento.target.querySelector('button[type="submit"]');
  boton.disabled = true;
  const editando = admin$("petId").value !== "";
  try {
    const formulario = new FormData(evento.target);
    const datosMascota = Object.fromEntries(formulario.entries());
    const accion = editando ? "editar-mascota" : "nueva-mascota";
    await enviarJson(`api/administracion.php?action=${accion}`, datosMascota);
    cancelarEdicionMascota();
    await cargarResumen();
    mostrarToast(editando ? "Cambios guardados." : "Mascota agregada al catálogo.");
  } catch (error) {
    mostrarToast(error.message);
  } finally {
    boton.disabled = false;
  }
});

// Restaura la sesión y carga el panel cuando corresponde.
(async function inicializar() {
  try {
    const sesion = await solicitar("api/administracion.php?action=sesion");
    csrfToken = sesion.csrf;
    mostrarEstadoSesion(sesion.autenticado, sesion.nombre);
    if (!sesion.autenticado) limpiarAccesoAdmin();
    if (sesion.autenticado) await cargarResumen();
  } catch (error) {
    mensaje(admin$("loginMessage"), error.message);
  }
})();
