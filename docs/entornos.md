# Entornos

## Variables (`.env`, nunca en git)

Ver `.env.example`. Claves:

| Variable | Uso |
|---|---|
| `APP_ENV` | `local` o `production`. En `production` no se muestran detalles de errores. |
| `APP_TZ` | Zona horaria. Por defecto `America/La_Paz`. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Conexión MariaDB/MySQL. |
| `LOG_DIR` | Carpeta de logs (por defecto `logs/`, bloqueada por `.htaccess`). |

`POS_ENV_FILE` (variable de entorno del servidor, opcional) permite poner el `.env` fuera de la
carpeta pública.

## Local

- XAMPP: `/Applications/XAMPP/xamppfiles` (Apache + MariaDB + PHP 8.2).
- Arrancar MySQL: XAMPP Manager → *Manage Servers* → MySQL → Start (pide clave de macOS).
- BD local: `pos_joker` = copia de producción (la BD `pos` vieja no se toca). Copias en `~/pos-backups/prod-AAAAMMDD-HHMM.sql.gz` (fuera del repo y de htdocs: tienen datos reales).
- Restaurar copia: `gunzip -c ~/pos-backups/<archivo>.sql.gz | /Applications/XAMPP/xamppfiles/bin/mysql -u root pos_joker`.
- Pruebas de BD: `.env.testing` apunta a la BD local de pruebas.

## Producción

- URL: `https://joker.ribersoft.com` · hosting cPanel con CloudLinux (límites de CPU/IO por cuenta: consultas pesadas se cortan con error 2006).
- MariaDB `11.4.x-MariaDB-cll-lve`; `wait_timeout=60`, `net_read_timeout=30`.
- MySQL remoto habilitado para el host `joker.ribersoft.com` (usuario `vnplktsg_daniel`, **tiene escritura**).
- **Pendiente**: crear usuario `vnplktsg_lectura` con solo `SELECT` para diagnósticos de IA.
- Credenciales de producción en local: `.env.produccion` (gitignored). Antes vivían en `video_tutorial_cajera/backup/classconexion.produccion.php` (borrar cuando exista el `.env.produccion`).
- Despliegue: **por validar** (¿FTP, git pull, cPanel Git?). Al desplegar la spec 001 hay que crear `.env` en el servidor **antes** de subir el código.
