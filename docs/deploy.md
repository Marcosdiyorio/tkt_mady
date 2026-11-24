# Deploy — tkt Mady en cPanel / FTP

**Destino:** `https://tkt.diyorio.com.ar`
**Supuesto:** cPanel estándar, PHP 8.1+ y MariaDB/MySQL actual. No se asume SSH.
**Regla:** no subir `inferencia de datos/`, `tickets_final.csv`, `docs/`,
`tests/`, `docker/`, `docker-compose.yml`, `.env`, `.git` ni mockups.

## 1. Preparar el paquete local

```bash
# En el entorno Docker, con schema+seed ya importados:
docker compose exec -T web php sql/import_csv.php \
  --file=/var/www/html/tickets_final.csv \
  --emit-sql=/var/www/html/storage/tickets_import.sql

docker compose exec -T web php -l $(find . -name '*.php' -not -path './inferencia de datos/*')
docker compose exec -T web php tests/run_all.sh
```

Generar un ZIP solo con la app:

```bash
zip -r tkt-mady-app.zip . \
  -x 'inferencia de datos/*' 'tickets_final.csv' 'docs/*' 'tests/*' \
     'docker/*' 'docker-compose.yml' '.env' '.git/*' '.opencode/*' \
     'storage/logs/*' 'storage/cache/*' 'storage/tmp/*' 'storage/*.sql' '*.md'
```

> `tickets_import.sql` se genera aparte y se importa por phpMyAdmin. No hace
> falta subirlo al docroot.

## 2. Crear la base en cPanel

1. cPanel → **MySQL Databases**.
2. Crear base `tktmady` (o el prefijo que asigne cPanel).
3. Crear usuario y contraseña fuertes; asignar ALL PRIVILEGES.
4. Anotar host, nombre, usuario y contraseña.

## 3. Subir archivos

1. cPanel → **File Manager** → docroot del subdominio
   (`public_html/tkt` o similar).
2. Subir `tkt-mady-app.zip` y extraer.
3. Verificar que `index.php`, `api/`, `inc/`, `assets/` queden en la raíz del
   docroot.
4. Permisos: carpetas 755, archivos 644; `storage/` escribible por el usuario de
   cPanel (775).

## 4. Configuración

Crear `inc/config.local.php` con:

```php
<?php
declare(strict_types=1);
return [
    'app' => [
        'env' => 'production',
        'debug' => false,
        'url' => 'https://tkt.diyorio.com.ar',
    ],
    'db' => [
        'host' => 'localhost',
        'port' => '3306',
        'name' => '...',
        'user' => '...',
        'pass' => '...',
    ],
];
```

- No versionar este archivo.
- Verificar `display_errors=0` y `log_errors=1` en el PHP del hosting.

## 5. Importar la base

Por phpMyAdmin, en este orden:

1. `sql/schema.sql`
2. `sql/seed.sql`
3. `storage/tickets_import.sql` (generado localmente)

Verificar:

```sql
SELECT COUNT(*) FROM tickets;                 -- 752
SELECT COUNT(*) FROM tickets WHERE estado_id IN
  (SELECT id FROM estados WHERE es_final=0);  -- 3
SELECT ultimo FROM contador_tickets;          -- 752
SELECT COUNT(*) FROM clientes;                -- 27
SELECT COUNT(*) FROM proveedores;             -- 13
SELECT COUNT(*) FROM subtipos;                -- 30
```

## 6. Primer acceso y seguridad

1. Entrar con `admin` / `<password-admin>`.
2. **Cambiar la contraseña de admin y de viewer** desde Configuración → Usuarios.
3. Configuración → IA:
   - Pegar la **API key nueva** de Groq (revocar la vieja).
   - “Actualizar modelos” y elegir el modelo.
   - “Probar conexión”.
4. Verificar que Carga rápida no muestre key ni modelo.
5. Configuración → Sistema: PHP, MariaDB, extensiones, `storage`, formato de
   export.

## 7. HTTPS y hardening

- Activar AutoSSL / Let's Encrypt en cPanel.
- Forzar HTTPS.
- Verificar que `.htaccess` esté presente y que devuelva 403 en:
  `/inc/config.local.php`, `/sql/`, `/tests/`, `/storage/`, `/docs/`.
- No subir el CSV ni la carpeta de inferencia.
- `X-Robots-Tag: noindex` ya está en `.htaccess`.

## 8. Backup

- cPanel → Backup: base + archivos.
- Programar backup diario de la DB y semanal de archivos.
- Guardar fuera del docroot.
- Antes de cada actualización: dump de DB y copia del release anterior.

## 9. Smoke productivo

- [ ] Login admin y viewer.
- [ ] Dashboard muestra 752 y 3 pendientes.
- [ ] Filtros y tabs.
- [ ] Export Excel abre en Excel/LibreOffice.
- [ ] Carga rápida con texto real y guardado.
- [ ] Carga completa crea/edita.
- [ ] Configuración IA guarda y consulta modelos.
- [ ] Catálogos y usuarios.
- [ ] Mobile 390px, dark/light.
- [ ] Viewer no accede a admin.
- [ ] Logs sin errores.

## 10. Rollback

1. Restaurar el dump previo de la DB.
2. Restaurar la carpeta del release anterior.
3. Verificar login y dashboard.
4. Registrar el incidente en `docs/fallas.md`.
