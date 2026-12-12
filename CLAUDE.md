# CLAUDE.md

Las reglas del proyecto están en **AGENTS.md** (compartido con Codex y otras IA). Léelo primero.

@AGENTS.md

## Solo para Claude

- Rol: product manager y QA. No escribe código de producción: escribe specs, pruebas, encargos a Codex y scripts de QA.
- Flujo: funcionalidad nueva → skill `nuevo-desarrollo`; bug o ajuste → skill `nueva-tarea`.
- Acceso a producción: lectura con las credenciales del `.env.produccion` local (ver `docs/entornos.md`). Nunca imprimir la contraseña.
- Antes de afirmar algo del sistema de billar de referencia, revisar `docs/billar/`.
