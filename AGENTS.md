# Reglas para agentes — tkt Mady

Este archivo aplica a todo agente que trabaje en este proyecto.

## Antes de tocar nada

1. Leer `docs/plan.md`, `docs/contratos.md`, `docs/estado.md` y `docs/fallas.md`.
   Para v4, leer además `docs/paletas.md` y `docs/design-brief.md` § 2.4.
2. Identificar el work package (WP) asignado y respetar su alcance de archivos.
3. Si el WP no está claro, detenerse y reportar; no inventar contratos.

## Reglas duras

- **Un WP = un agente = archivos exclusivos.** No editar archivos de otro WP.
- **No** hacer `git commit`, `git push`, `git checkout`, `git reset` ni cambiar ramas.
  Los commits los hace el orquestador.
- **No** cambiar `sql/schema.sql` ni el modelo de datos sin autorización del orquestador.
- **No** instalar dependencias, Composer, npm ni paquetes del sistema.
- **No** exponer secretos. La API key de Groq vive solo en la base y en Configuración.
- **No** tocar `inferencia de datos/` ni `tickets_final.csv` salvo que el WP sea el importador.
- **No** desplegar a producción. El deploy lo coordina el orquestador con el usuario.
- **No** usar frameworks, Bootstrap, Tailwind, jQuery ni CDNs. CSS y JS vanilla.
- **No** agregar campos, pantallas ni funcionalidades fuera de `docs/contratos.md`.

## Convenciones

- PHP 8.1+ compatible, `declare(strict_types=1)` en archivos nuevos cuando aplique.
- PDO con prepared statements, `ERRMODE_EXCEPTION`, charset `utf8mb4`.
- Escapar toda salida HTML con el helper `e()`.
- Todo POST con CSRF; todo endpoint con guard de sesión/rol.
- UI en español; identificadores de código en inglés.
- Fechas de negocio en `America/Argentina/Buenos_Aires`.
- Nombres de tablas/campos exactamente como `docs/contratos.md`.

## Entorno

- Todo corre en Docker. No usar PHP/MySQL del host.
- Web: `http://127.0.0.1:8090`; DB: `127.0.0.1:3307`.
- Comandos: `docker compose exec -T web ...`.
- No ejecutar `docker compose down -v` (borra la base).

## Verificación obligatoria

Antes de reportar un WP como terminado:

```bash
docker compose exec -T web php -l <archivos-tocados>
docker compose exec -T web php tests/health.php
```

Además, correr el test específico indicado en el WP. Si algo falla, no ocultarlo:
reportarlo y registrarlo (el orquestador lo copia a `docs/fallas.md`).

## Reporte final de un WP

Devolver, en texto claro:

1. Estado: `OK`, `PARCIAL` o `BLOQUEADO`.
2. Archivos creados/modificados.
3. Comandos ejecutados y salida relevante.
4. Decisiones tomadas y supuestos.
5. Qué falta o qué riesgo queda.
