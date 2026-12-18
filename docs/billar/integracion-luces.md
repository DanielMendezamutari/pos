# Sistema de billar de referencia y control de luces

## Origen

Carpeta `billar-docker/` = configuración Docker del sistema que el billar usa hoy (software de
terceros, imágenes `jsoliz064/gestion-billar:v1` y `jsoliz064/luces-billar:v1`, plataforma amd64).
El código **no está en el repo**, solo dentro de las imágenes. Para leerlo:

```sh
docker pull jsoliz064/luces-billar:v1 && docker pull jsoliz064/gestion-billar:v1
docker create --name x-luces jsoliz064/luces-billar:v1 && docker cp x-luces:/app ./luces && docker rm x-luces
docker create --name x-gest jsoliz064/gestion-billar:v1 && docker cp x-gest:/var/www/html ./gestion && docker rm x-gest
```

No copiar su código al repo. Se usa como referencia de comportamiento.
**Por validar con el dueño**: derechos de uso/licencia de ese software.

## Piezas

| Servicio | Tecnología | Puerto |
|---|---|---|
| `gestion-billar` | Laravel (modelos `Mesa`, `MesaMantenimiento`, `PosSesion`, `PosOrden`, `PosOrdenDetalle`, `PosOrdenPago`, `Pedido`, `MetodoPago`) | `GESTION_BILLAR_PORT` |
| `luces-billar` | Node/Express (`server.js`, ~160 líneas) | 4000 |
| reservas | (externo) | 8000 |
| `mysql-billar` | MySQL 8.0 | 3306 |

Laravel llama a luces desde `app/Traits/ServerTrait.php` con `HOST_LUCES` y `MODE_LUCES`.

## API del microservicio de luces

- `POST /switch` body `{ ip, port, deviceid, outlet, action, device }` → prende/apaga ahora.
- `POST /schedule-switch` → programa el cambio con `node-cron` para una fecha/hora y avisa a `GESTION_HOST`.

## Protocolos de los relés (lo que importa para nosotros)

| `device` | Llamada HTTP en la LAN |
|---|---|
| Sonoff MiniR3 (DIY/LAN) | `POST http://{ip}:{port}/zeroconf/switches` con `deviceid` y `outlet` |
| Sonoff R3 | `POST http://{ip}:{port}/zeroconf/switch` con `deviceid` |
| Shelly | `GET http://{ip}/relay/{deviceid}?turn=on\|off` |

Timeout usado: 6 s. Son llamadas simples dentro de la red local: **nuestro sistema puede hablar
directo con los relés**, sin depender del microservicio del tercero.

## Restricción clave

El servidor en la nube no puede llegar a IPs `192.168.x.x` del billar. Por eso el control de
mesas/luces debe correr en un **servidor local** (ver `docs/roadmap.md`, fase 3).
