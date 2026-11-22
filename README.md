# OIRS Digital — Salud Padre Las Casas (Plugin WordPress)

Módulo institucional de gestión OIRS (Oficina de Información, Reclamos y Sugerencias) y encuestas anónimas de satisfacción usuaria para el Departamento de Salud Municipal de Padre Las Casas.

## 1. Requisitos del Entorno

- **Sistema Operativo:** Windows 10 o superior (compatible con entornos LAMP/XAMPP).
- **Servidor Web:** Apache 2.4 con `mod_rewrite` y soporte `.htaccess` habilitados.
- **PHP:** 8.2 o superior (extensiones `mysqli`, `curl`, `json`, `mbstring`, `dom`, `xml`).
- **Base de Datos:** MySQL 8.0 / MariaDB 10.4+ con motor transaccional `InnoDB`.
- **CMS:** WordPress 6.0 o superior.
- **Gestor de Dependencias:** Composer 2.x (para PHPUnit y autoload de clases).

## 2. Arquitectura y Estructura del Proyecto

```text
oirs-digital/
├── oirs-digital.php                    /* Bootstrap del plugin, constantes, hook de activación y carga */
├── composer.json                       /* Configuración de Composer (PHPUnit ^11.0 y classmap includes/) */
├── .gitignore                          /* Exclusiones de vendor/, temporales y storage/logs/*.json */
├── README.md                           /* Manual técnico y guía reproducible de instalación */
├── includes/
│   ├── class-oirs-database.php         /* DDL MySQL InnoDB (PK, FK ON DELETE RESTRICT, índices), roles RBAC y seeder */
│   ├── class-oirs-audit-logger.php     /* Persistencia híbrida de trazabilidad JSON por folio con LOCK_EX */
│   ├── class-oirs-services.php         /* Lógica pura (RUT Módulo 11, días hábiles, SLA Ley 20.584, folios) */
│   ├── class-oirs-rest-controller.php  /* WP REST API (/wp-json/oirs/v1/*) con RBAC, Anti-IDOR y WP Nonces */
│   └── class-oirs-shortcodes.php       /* 4 shortcodes operativos, assets, OIRS_CONFIG y creación de páginas */
├── assets/
│   ├── css/oirs-styles.css             /* Hoja de estilos institucional (#146c43, alerta SLA #FF3B30, responsive) */
│   └── js/oirs-app.js                  /* Lógica cliente AJAX (Vanilla JS, fetch, construcción segura DOM) */
├── storage/
│   └── logs/
│       ├── .htaccess                   /* Bloqueo HTTP directo (Require all denied / Deny from all) */
│       └── .gitkeep                    /* Preserva el directorio en Git sin versionar logs .json */
└── tests/
    ├── TestServiciosOIRS.php           /* Pruebas unitarias PHPUnit de OIRS_Services */
    ├── TestAuditLogger.php             /* Pruebas unitarias PHPUnit de OIRS_Audit_Logger */
    ├── verify_db_integrity.php         /* Verificación real de InnoDB, FKs, NOT NULL y ON DELETE RESTRICT */
    ├── run_api_security_and_load.php   /* Suite real HTTP de integración, CSRF/XSS/Anti-IDOR/RBAC y carga */
    └── oirs_postman_collection.json    /* Colección importable Postman v2.1 para pruebas manuales */
```

## 3. Instalación Reproducible Paso a Paso

1. **Ubicar el plugin en WordPress:**
   Clonar o copiar el repositorio dentro de la ruta de plugins de su instalación local de WordPress:
   ```powershell
   cd <RUTA_WORDPRESS>\wp-content\plugins
   git clone <URL_DEL_REPOSITORIO> oirs-digital
   cd oirs-digital
   ```

2. **Instalar dependencias de desarrollo (PHPUnit):**
   ```powershell
   composer install
   ```

3. **Configurar la clave semilla local (sin hardcodear secretos en el código):**
   Editar `<RUTA_WORDPRESS>/wp-config.php` agregando la siguiente constante antes de `/* That's all, stop editing! */`:
   ```php
   define( 'OIRS_DEMO_SEED_PASS', '<CLAVE_DEMO_LOCAL>' );
   ```
   *(Si no se define, el seeder generará contraseñas aleatorias seguras de 16 caracteres mediante `wp_generate_password()`.)*

4. **Configurar Enlaces Permanentes en WordPress:**
   Ingresar a **WP Admin → Ajustes → Enlaces permanentes**, seleccionar **Nombre de la entrada (`/%postname%/`)** y guardar cambios (requerido para habilitar `/wp-json/oirs/v1/` y los slugs de páginas).

5. **Activar el plugin:**
   Ingresar a **WP Admin → Plugins**, localizar **OIRS Digital - Salud Padre Las Casas** y hacer clic en **Activar**.
   Al activarse, el plugin ejecuta de forma idempotente:
   - Creación de tablas InnoDB (`wp_oirs_cesfam`, `wp_oirs_folios`, `wp_oirs_encuestas`) con claves foráneas reales.
   - Registro de roles RBAC (`oirs_encargado_cesfam`, `oirs_encargado_depto`) y capacidades en `administrator`.
   - Siembra de 4 establecimientos CESFAM, 3 usuarios demostrativos, 4 folios con su bitácora JSON inicial y 3 encuestas anónimas.
   - Publicación automática de las 4 páginas operativas:
     - `/oirs-solicitud/` (`[oirs_formulario_rsc]`)
     - `/oirs-encuesta/` (`[oirs_encuesta_anonima]`)
     - `/oirs-bandeja/` (`[oirs_bandeja_admin]`)
     - `/oirs-dashboard/` (`[oirs_dashboard_depto]`)

## 4. Guía de Uso por Rol

| Rol | Usuario Demo | Permisos y Vistas Habilitadas |
| :--- | :--- | :--- |
| **Ciudadano (Público)** | Sin sesión | Acceso a `/oirs-solicitud/` (ingreso RSC con RUT/teléfono opcionales y botón *Limpiar todo*) y `/oirs-encuesta/` (encuesta estrictamente anónima). |
| **Encargado OIRS CESFAM** | `oirs_cesfam1` (CESFAM Padre Las Casas) / `oirs_cesfam2` (CESFAM Pulmahue) | Acceso a `/oirs-bandeja/` filtrado estrictamente por su `id_cesfam` (protección Anti-IDOR HTTP 403). Puede consultar detalle, bitácora JSON, cambiar estado y registrar respuesta certificada. Sin acceso a `/oirs-dashboard/`. |
| **Encargado OIRS Depto. Salud** | `oirs_depto` | Acceso de solo lectura global en `/oirs-bandeja/` (con filtro por CESFAM) y acceso completo a `/oirs-dashboard/` con métricas consolidadas comunales. Modificación de estados denegada con HTTP 403. |
| **Administrador WordPress** | Usuario admin WP | Acceso completo de gestión operativa, supervisión global y métricas departamentales. |

## 5. Ejecución de Pruebas y Evidencias

Desde la raíz del plugin (`wp-content/plugins/oirs-digital`):

1. **Pruebas unitarias aisladas (PHPUnit — Lógica pura y Auditoría JSON):**
   ```powershell
   .\vendor\bin\phpunit
   ```
   *(También compatible pasando los archivos de prueba directamente: `.\vendor\bin\phpunit tests/TestServiciosOIRS.php tests/TestAuditLogger.php`.)*

2. **Verificación real de integridad MySQL/MariaDB (InnoDB, FKs, NOT NULL y ON DELETE RESTRICT):**
   ```powershell
   php tests/verify_db_integrity.php
   ```

3. **Suite real HTTP de integración, seguridad (CSRF, XSS, Anti-IDOR, RBAC) y estrés concurrente (50 peticiones):**
   ```powershell
   php tests/run_api_security_and_load.php
   ```

4. **Pruebas manuales en Postman:**
   Importar `tests/oirs_postman_collection.json`, configurar `base_url` (`http://localhost/oirs-plc`) y los tokens `public_nonce` / `wp_nonce` obtenidos desde las sesiones activas en el navegador.
