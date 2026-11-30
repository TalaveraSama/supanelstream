# Tema XUI.one

Tema visual inspirado en XUI.one 1.5.13 para el panel propio. No copia código del
original: reproduce la paleta y la jerarquía observadas en el laboratorio.

Es el tema **por defecto**: el panel arranca con `xuione` salvo que se
elija otro en `localStorage`.

## Uso

El botón de tema de la cabecera rota en este orden:

```text
claro → XUI.one → oscuro → claro
```

Se guarda en `localStorage` con la clave `fpc_theme` y el valor `xuione`.

## Qué cambia

| Elemento | Tema XUI.one |
|---|---|
| Cabecera | degradado teal `#0f7b8a → #0d5f6b`, iconos blancos |
| Sidebar | `#2f353f`; activo en degradado marrón `#b45309 → #92400e` |
| Fondo | `#f4f6fb`; tarjetas blancas con sombra suave |
| Tarjetas de métricas | 6 colores: violeta, verde, cian, rosa, azul, naranja |
| Tablas | cabecera en mayúsculas, filas densas, hover claro |
| Botón primario | degradado naranja `#f39c12 → #e67e22` |

## Capturas

![Login](xui-theme-login.png)
![Dashboard](xui-theme-dashboard.png)
![Streams](xui-theme-streams.png)
![Lines](xui-theme-lines.png)

## Archivos

- `web/src/theme.ts` — tipo `Theme`, persistencia y clases del `body`.
- `web/src/App.vue` — ciclo de temas e icono.
- `web/src/styles.css` — bloque `body.theme-xuione`.
