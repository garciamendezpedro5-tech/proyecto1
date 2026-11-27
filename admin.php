<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Administración · Hogar de Patitas</title>
  <link rel="stylesheet" href="estilo.css?v=6">
</head>
<body class="admin-page">
  <!-- Navegación del panel -->
  <header>
    <nav class="nav container">
      <a class="brand" href="index.html"><span class="brand-mark">🐾</span> hogar de patitas</a>
      <div class="nav-actions">
        <a class="btn btn-light" href="index.html">Volver al sitio</a>
        <button class="btn btn-light" id="logoutAdmin" type="button" hidden>Cerrar sesión</button>
      </div>
    </nav>
  </header>

  <main class="container admin-main">
    <!-- Acceso privado del administrador -->
    <section class="admin-login-card" id="adminLogin">
      <div class="admin-login-mark" aria-hidden="true">🐾</div>
      <span class="section-kicker">Área privada</span>
      <h1>Panel de administración</h1>
      <p class="admin-lead">Inicia sesión para consultar usuarios, atender solicitudes y administrar las mascotas en adopción.</p>
      <p class="admin-message" id="loginMessage" role="alert" hidden></p>
      <form class="modal-form" id="adminLoginForm" autocomplete="off">
        <div class="field"><label for="adminUsername">Usuario</label><input id="adminUsername" name="usuario" required autocomplete="off"></div>
        <div class="field"><label for="adminPassword">Contraseña</label><input id="adminPassword" name="contrasena" type="password" required autocomplete="new-password"></div>
        <button class="btn btn-primary" type="submit">Iniciar sesión</button>
      </form>
    </section>

    <section id="adminDashboard" hidden>
      <!-- Resumen y accesos a las secciones del panel -->
      <div class="admin-heading">
        <div class="admin-welcome">
          <span class="admin-welcome-kicker">PANEL DE CONTROL · HOGAR DE PATITAS</span>
          <h1>Hola, <span id="adminName"></span></h1>
          <p>Un resumen de las adopciones y mascotas que estás ayudando a encontrar un hogar.</p>
        </div>
        <div class="admin-welcome-art" aria-hidden="true"><span>🐾</span><i>♡</i></div>
      </div>
      <p class="admin-message" id="dashboardMessage" role="status" hidden></p>
      <div class="admin-stats" id="adminStats"></div>

      <nav class="admin-tabs" aria-label="Secciones de administración">
        <button class="admin-tab active" type="button" data-tab="solicitudes">Solicitudes</button>
        <button class="admin-tab" type="button" data-tab="usuarios">Usuarios</button>
        <button class="admin-tab" type="button" data-tab="mascotas">Mascotas</button>
      </nav>

      <!-- Solicitudes recibidas y acciones para responderlas -->
      <section class="admin-panel" id="panel-solicitudes">
        <div class="admin-section-heading"><div><h2>Solicitudes de adopción</h2><p>Revisa los datos compartidos por cada persona y decide si aceptas la solicitud.</p></div></div>
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Solicitante</th><th>Mascota</th><th>Contacto</th><th>Motivación</th><th>Estado / acción</th></tr></thead>
          <tbody id="requestsTable"></tbody>
        </table></div>
      </section>

      <!-- Personas registradas -->
      <section class="admin-panel" id="panel-usuarios" hidden>
        <div class="admin-section-heading"><div><h2>Usuarios registrados</h2><p>Información recopilada durante el inicio de sesión y las solicitudes.</p></div></div>
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Nombre</th><th>Correo electrónico</th><th>ID de usuario</th></tr></thead>
          <tbody id="usersTable"></tbody>
        </table></div>
      </section>

      <!-- Alta, edición y listado de mascotas -->
      <section class="admin-panel" id="panel-mascotas" hidden>
        <div class="admin-section-heading"><div><h2>Mascotas en adopción</h2><p>Agrega nuevos perros y gatos para que aparezcan en el catálogo público.</p></div></div>
        <form class="pet-admin-form" id="newPetForm">
          <input type="hidden" id="petId" name="mascotaId">
          <div class="pet-form-heading"><h3 id="petFormTitle">Agregar mascota</h3></div>
          <div class="field"><label for="petName">Nombre</label><input id="petName" name="nombre" required maxlength="100"></div>
          <div class="field"><label for="petSpecies">Animal</label><select id="petSpecies" name="especie" required><option value="Perro">Perro</option><option value="Gato">Gato</option></select></div>
          <div class="field"><label for="petBreed">Raza</label><input id="petBreed" name="raza" required maxlength="100"></div>
          <div class="field"><label for="petAge">Edad</label><select id="petAge" name="edad" required><option value="Cachorro">Cachorro</option><option value="Joven">Joven</option><option value="Adulto">Adulto</option></select></div>
          <div class="field pet-photo-field"><label for="petPhoto">Foto (URL o ruta relativa)</label><input id="petPhoto" name="foto" required maxlength="255" placeholder="fotos/nombre.jpg"></div>
          <div class="pet-form-actions">
            <button class="btn btn-primary" id="savePetButton" type="submit">Agregar mascota</button>
            <button class="btn btn-light" id="cancelPetEdit" type="button" hidden>Cancelar edición</button>
          </div>
        </form>
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Nombre</th><th>Animal</th><th>Raza</th><th>Edad</th><th>Estado</th><th>Acciones</th></tr></thead>
          <tbody id="petsTable"></tbody>
        </table></div>
      </section>
    </section>
  </main>

  <!-- Avisos y lógica del panel -->
  <div class="toast" id="adminToast" role="status" aria-live="polite"></div>
  <script src="admin.js?v=5"></script>
</body>
</html>
