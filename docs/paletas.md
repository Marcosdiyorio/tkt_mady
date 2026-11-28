# Paletas v4 — tkt Mady

**Vigente desde:** 2026-11-28. **Plan:** `docs/plan.md` § 11.
**Contrato:** `docs/contratos.md` § 14.2.

Este documento es la fuente de verdad de las cuatro apariencias. La apariencia
es **global** (la elige un admin en Configuración → Apariencia) y se aplica a
todo el equipo desde el servidor. El modo claro/oscuro sigue siendo **por
navegador** (`data-theme`) y es independiente de la paleta (`data-palette`).

---

## 1. Reglas de implementación

1. El `<html>` de **todas** las pantallas PHP (login y app) lleva
   `data-palette="verde|azul|sepia|mady"`, resuelto en el servidor con
   `apariencia_current()`. Nunca se lee de `localStorage` ni de una cookie.
2. `verde` es el valor por defecto y el fallback ante cualquier error de DB,
   valor inválido o tabla faltante. La app nunca debe fallar por la apariencia.
3. `app.js` y el script anti-flash del tema **no** tocan `data-palette`.
4. Las paletas solo redefinen tokens. No cambian componentes, radios,
   tipografías, estructura ni los colores de `estados`/`prioridades` que vienen
   de la DB.
5. El orden en `assets/css/style.css` es obligatorio: base verde claro →
   verde oscuro → Azul claro → Azul oscuro → Sepia claro → Sepia oscuro →
   Mady claro → Mady oscuro. Los selectores de paleta oscura usan
   `:root[data-theme="dark"][data-palette="…"]` para ganar especificidad.
6. La marca `assets/img/mark.svg` se conserva en Verde, Azul y Sepia. En Mady
   oscuro se usa `assets/img/mark-mady.svg` (variante violeta/cian/naranja),
   elegida en servidor con `apariencia_mark()`; si QA concluye que la marca
   original alcanza, se puede omitir la variante y dejar constancia.
7. Contraste mínimo AA (4.5:1) en texto normal sobre `--bg`/`--card` y en
   pills/estados. Los pares principales ya están verificados en este documento.
8. No usar CDN ni fuentes nuevas. Las tipografías v3 no cambian.

---

## 2. Verde (actual, default)

### 2.1 Claro

```css
:root {
  color-scheme: light;

  --bg: #EDF0E9;
  --bg-2: #E4E9E1;
  --card: #FCFDF9;
  --ink: #1B2A24;
  --muted: #55655A;
  --line: #D7DFD6;

  --brand: #1F6F5F;
  --brand-2: #3E9B83;
  --accent: #E4A13A;
  --high: #C95549;
  --info: #3E7EA6;
  --pending: #8064A8;
  --ok: #2F8B69;

  --soft: #E7EDE5;
  --hover: #F3F6F0;
  --shadow: 0 1px 0 rgba(27, 42, 36, .05);
  --shadow-lg: 0 18px 40px rgba(27, 42, 36, .14);

  --series-1: #1F6F5F;
  --series-2: #E4A13A;
  --series-3: #C95549;
  --series-4: #3E7EA6;
  --series-5: #8064A8;
  --series-6: #7C9A6D;

  --warn: var(--accent);
  --ok-bg: #E3F0E9;   --ok-fg: #1F5F46;
  --warn-bg: #F6EBD5; --warn-fg: #7A5416;
  --high-bg: #F7E3DF; --high-fg: #9B3B31;
  --info-bg: #E2EEF5; --info-fg: #275E80;
  --pending-bg: #ECE6F5; --pending-fg: #5C3F88;
  --pending-line: rgba(128, 100, 168, .35);
  --ia-bg: #ECE6F5; --ia-fg: #5C3F88; --ia: #8064A8;
  --brand-ring: rgba(31, 111, 95, .22);

  --brand-bg: #E3EDE8;   --brand-fg: #1F5F52;
  --closed-bg: #E6EAE7;  --closed-fg: #3B4A43;
  --series-other: #7A8C80;
  --pending-tint: rgba(128, 100, 168, .06);
  --pending-tint-hover: rgba(128, 100, 168, .12);
  --pending-ring: rgba(128, 100, 168, .35);
  --ia-ring: rgba(128, 100, 168, .35);
  --backdrop: rgba(11, 23, 20, .55);
  --on-brand: #FFFFFF;
  --on-high: #FFFFFF;
}
```

### 2.2 Oscuro

```css
:root[data-theme="dark"] {
  color-scheme: dark;

  --bg: #0D1713;
  --bg-2: #12201A;
  --card: #16261F;
  --ink: #E6EFE7;
  --muted: #92A79A;
  --line: #273A31;

  --brand: #6BC9B0;
  --brand-2: #9DE0CA;
  --accent: #F2BF66;
  --high: #F08C7D;
  --info: #7BB6D8;
  --pending: #B79BDD;
  --ok: #6CD3A3;

  --soft: #1A2D24;
  --hover: #1A2B23;
  --shadow: 0 1px 0 rgba(0, 0, 0, .35);
  --shadow-lg: 0 18px 40px rgba(0, 0, 0, .5);

  --series-1: #6BC9B0;
  --series-2: #F2BF66;
  --series-3: #F08C7D;
  --series-4: #7BB6D8;
  --series-5: #B79BDD;
  --series-6: #A5C18F;

  --warn: var(--accent);
  --ok-bg: #122A20;   --ok-fg: #8FE3B8;
  --warn-bg: #2C2413; --warn-fg: #F6D48C;
  --high-bg: #301A18; --high-fg: #F4A79B;
  --info-bg: #122633; --info-fg: #A6D4EC;
  --pending-bg: #231B33; --pending-fg: #C9B4E8;
  --pending-line: rgba(183, 155, 221, .35);
  --ia-bg: #231B33; --ia-fg: #C9B4E8; --ia: #B79BDD;
  --brand-ring: rgba(107, 201, 176, .25);

  --brand-bg: #122A24;   --brand-fg: #8FE3CB;
  --closed-bg: #202E28;  --closed-fg: #A9BCB1;
  --series-other: #92A79A;
  --pending-tint: rgba(183, 155, 221, .08);
  --pending-tint-hover: rgba(183, 155, 221, .14);
  --pending-ring: rgba(183, 155, 221, .35);
  --ia-ring: rgba(183, 155, 221, .35);
  --backdrop: rgba(0, 0, 0, .65);
  --on-brand: #0D1713;
  --on-high: #1B2A24;
}
```

---

## 3. Azul

### 3.1 Claro

```css
:root[data-palette="azul"] {
  color-scheme: light;

  --bg: #E9EEF4;
  --bg-2: #DFE7EF;
  --card: #FBFCFE;
  --ink: #14243A;
  --muted: #50627A;
  --line: #D2DDE9;

  --brand: #1F5F9E;
  --brand-2: #3C82C4;
  --accent: #E0A03C;
  --high: #C24C55;
  --info: #3E7EA6;
  --pending: #6B5FA8;
  --ok: #2E8B6E;

  --soft: #E1E9F2;
  --hover: #F1F5FA;
  --shadow: 0 1px 0 rgba(20, 36, 58, .05);
  --shadow-lg: 0 18px 40px rgba(20, 36, 58, .14);

  --series-1: #1F5F9E;
  --series-2: #E0A03C;
  --series-3: #C24C55;
  --series-4: #6FA8D6;
  --series-5: #6B5FA8;
  --series-6: #5E8B78;

  --warn: var(--accent);
  --ok-bg: #E2F0EA;   --ok-fg: #1F5F49;
  --warn-bg: #F7ECD9; --warn-fg: #7A5416;
  --high-bg: #F7E4E4; --high-fg: #973A44;
  --info-bg: #E1EDF7; --info-fg: #235B86;
  --pending-bg: #EAE7F6; --pending-fg: #4F438C;
  --pending-line: rgba(107, 95, 168, .35);
  --ia-bg: #EAE7F6; --ia-fg: #4F438C; --ia: #6B5FA8;
  --brand-ring: rgba(31, 95, 158, .22);

  --brand-bg: #E2ECF6;   --brand-fg: #1B5288;
  --closed-bg: #E5EAF0;  --closed-fg: #3B4A5C;
  --series-other: #7E8FA3;
  --pending-tint: rgba(107, 95, 168, .06);
  --pending-tint-hover: rgba(107, 95, 168, .12);
  --pending-ring: rgba(107, 95, 168, .35);
  --ia-ring: rgba(107, 95, 168, .35);
  --backdrop: rgba(8, 20, 36, .55);
  --on-brand: #FFFFFF;
  --on-high: #FFFFFF;
}
```

### 3.2 Oscuro

```css
:root[data-theme="dark"][data-palette="azul"] {
  color-scheme: dark;

  --bg: #0A1420;
  --bg-2: #0F1D2C;
  --card: #132235;
  --ink: #E6EEF8;
  --muted: #93A8BF;
  --line: #25384D;

  --brand: #6FAEE6;
  --brand-2: #9ACBF2;
  --accent: #F0B45E;
  --high: #F08C8C;
  --info: #7BB6D8;
  --pending: #B3A6E8;
  --ok: #6CD3B0;

  --soft: #172A3D;
  --hover: #16283A;
  --shadow: 0 1px 0 rgba(0, 0, 0, .35);
  --shadow-lg: 0 18px 40px rgba(0, 0, 0, .5);

  --series-1: #6FAEE6;
  --series-2: #F0B45E;
  --series-3: #F08C8C;
  --series-4: #9ACBF2;
  --series-5: #B3A6E8;
  --series-6: #8FC6A8;

  --warn: var(--accent);
  --ok-bg: #102A24;   --ok-fg: #8FE3C0;
  --warn-bg: #2C2413; --warn-fg: #F6D48C;
  --high-bg: #301C1E; --high-fg: #F4A7A7;
  --info-bg: #102636; --info-fg: #A6D4EC;
  --pending-bg: #201D34; --pending-fg: #C9BCF0;
  --pending-line: rgba(179, 166, 232, .35);
  --ia-bg: #201D34; --ia-fg: #C9BCF0; --ia: #B3A6E8;
  --brand-ring: rgba(111, 174, 230, .25);

  --brand-bg: #102839;   --brand-fg: #9ACBF2;
  --closed-bg: #1C2B3A;  --closed-fg: #A9BCCB;
  --series-other: #7E8FA3;
  --pending-tint: rgba(179, 166, 232, .08);
  --pending-tint-hover: rgba(179, 166, 232, .14);
  --pending-ring: rgba(179, 166, 232, .35);
  --ia-ring: rgba(179, 166, 232, .35);
  --backdrop: rgba(0, 0, 0, .65);
  --on-brand: #0A1420;
  --on-high: #14243A;
}
```

---

## 4. Sepia

### 4.1 Claro

```css
:root[data-palette="sepia"] {
  color-scheme: light;

  --bg: #F2EBDD;
  --bg-2: #E9E0CF;
  --card: #FCF8EE;
  --ink: #2E261C;
  --muted: #6B5D4A;
  --line: #DCCFB9;

  --brand: #7A4E2D;
  --brand-2: #A06A3E;
  --accent: #C58A35;
  --high: #B34A3C;
  --info: #4E6E7A;
  --pending: #7C5A86;
  --ok: #4F7A5A;

  --soft: #EDE4D4;
  --hover: #F7F1E5;
  --shadow: 0 1px 0 rgba(46, 38, 28, .05);
  --shadow-lg: 0 18px 40px rgba(46, 38, 28, .14);

  --series-1: #7A4E2D;
  --series-2: #C58A35;
  --series-3: #B34A3C;
  --series-4: #4E6E7A;
  --series-5: #7C5A86;
  --series-6: #6E7F58;

  --warn: var(--accent);
  --ok-bg: #E5EEDF;   --ok-fg: #3F6A4C;
  --warn-bg: #F4E6CB; --warn-fg: #7A5416;
  --high-bg: #F4DED8; --high-fg: #8E3A30;
  --info-bg: #E1EBEE; --info-fg: #355863;
  --pending-bg: #EDE3EF; --pending-fg: #674773;
  --pending-line: rgba(124, 90, 134, .35);
  --ia-bg: #EDE3EF; --ia-fg: #674773; --ia: #7C5A86;
  --brand-ring: rgba(122, 78, 45, .22);

  --brand-bg: #EADCCB;   --brand-fg: #68401F;
  --closed-bg: #E8E0D2;  --closed-fg: #524736;
  --series-other: #8C7C66;
  --pending-tint: rgba(124, 90, 134, .06);
  --pending-tint-hover: rgba(124, 90, 134, .12);
  --pending-ring: rgba(124, 90, 134, .35);
  --ia-ring: rgba(124, 90, 134, .35);
  --backdrop: rgba(30, 22, 12, .55);
  --on-brand: #FFFFFF;
  --on-high: #FFFFFF;
}
```

### 4.2 Oscuro

```css
:root[data-theme="dark"][data-palette="sepia"] {
  color-scheme: dark;

  --bg: #1A1510;
  --bg-2: #211B14;
  --card: #2A231A;
  --ink: #F0E6D6;
  --muted: #B3A28A;
  --line: #433728;

  --brand: #D2A26B;
  --brand-2: #E3BE8D;
  --accent: #E0B15E;
  --high: #E58C78;
  --info: #8FB4C0;
  --pending: #C3A8CF;
  --ok: #93C9A4;

  --soft: #332A1F;
  --hover: #2F271D;
  --shadow: 0 1px 0 rgba(0, 0, 0, .35);
  --shadow-lg: 0 18px 40px rgba(0, 0, 0, .5);

  --series-1: #D2A26B;
  --series-2: #E0B15E;
  --series-3: #E58C78;
  --series-4: #8FB4C0;
  --series-5: #C3A8CF;
  --series-6: #A8BE8E;

  --warn: var(--accent);
  --ok-bg: #1C2A1D;   --ok-fg: #9FD3AC;
  --warn-bg: #332711; --warn-fg: #F3CE8A;
  --high-bg: #331B18; --high-fg: #F3A99A;
  --info-bg: #1A2A30; --info-fg: #A9CFD9;
  --pending-bg: #2B2136; --pending-fg: #D3B7E3;
  --pending-line: rgba(195, 168, 207, .35);
  --ia-bg: #2B2136; --ia-fg: #D3B7E3; --ia: #C3A8CF;
  --brand-ring: rgba(210, 162, 107, .25);

  --brand-bg: #3A2E20;   --brand-fg: #E8C79A;
  --closed-bg: #332A1F;  --closed-fg: #C7B7A0;
  --series-other: #B3A28A;
  --pending-tint: rgba(195, 168, 207, .08);
  --pending-tint-hover: rgba(195, 168, 207, .14);
  --pending-ring: rgba(195, 168, 207, .35);
  --ia-ring: rgba(195, 168, 207, .35);
  --backdrop: rgba(0, 0, 0, .65);
  --on-brand: #1A1510;
  --on-high: #2E261C;
}
```

---

## 5. Mady

Origen: `desa/diyorio` (`--bg:#05050a`, `--bg-2:#0a0a14`, `--orange:#ff7a00`,
`--coral:#ff5d6c`, `--purple:#8a2be2`, `--violet:#a855f7`, `--cyan:#38e8ff`,
`--text:#eef2ff`, `--muted:#8b93a7`, líneas violeta translúcidas).

**Criterio:** el modo oscuro es fiel al origen (fondo casi negro, violeta,
naranja y cian). El modo claro es una variante derivada para que la paleta no
obligue a usar dark: mismo acento violeta/naranja sobre papel frío, con
contraste AA. Ambos modos quedan disponibles con el toggle de tema.

### 5.1 Claro (variante derivada)

```css
:root[data-palette="mady"] {
  color-scheme: light;

  --bg: #F1F2F8;
  --bg-2: #E7E9F3;
  --card: #FCFCFF;
  --ink: #12121E;
  --muted: #565A70;
  --line: #D9DCEA;

  --brand: #6A2BC2;
  --brand-2: #8A4BD8;
  --accent: #FF7A00;
  --high: #D6354E;
  --info: #1E86C9;
  --pending: #7B2FBF;
  --ok: #1F8F6F;

  --soft: #EAE7F5;
  --hover: #F5F3FB;
  --shadow: 0 1px 0 rgba(18, 18, 30, .05);
  --shadow-lg: 0 18px 40px rgba(18, 18, 30, .14);

  --series-1: #8A2BE2;
  --series-2: #FF7A00;
  --series-3: #FF5D6C;
  --series-4: #1E86C9;
  --series-5: #A855F7;
  --series-6: #1F8F6F;

  --warn: var(--accent);
  --ok-bg: #E1F4ED;   --ok-fg: #176B52;
  --warn-bg: #FDECDC; --warn-fg: #8A4A00;
  --high-bg: #FCE3E7; --high-fg: #9E2638;
  --info-bg: #E1F0FA; --info-fg: #145E8C;
  --pending-bg: #F0E7FD; --pending-fg: #6320B0;
  --pending-line: rgba(123, 47, 191, .35);
  --ia-bg: #F0E7FD; --ia-fg: #6320B0; --ia: #7B2FBF;
  --brand-ring: rgba(106, 43, 194, .22);

  --brand-bg: #EEE8FB;   --brand-fg: #5A20A8;
  --closed-bg: #E7E8EF;  --closed-fg: #44475C;
  --series-other: #6E7285;
  --pending-tint: rgba(123, 47, 191, .06);
  --pending-tint-hover: rgba(123, 47, 191, .12);
  --pending-ring: rgba(123, 47, 191, .35);
  --ia-ring: rgba(123, 47, 191, .35);
  --backdrop: rgba(5, 5, 10, .65);
  --on-brand: #FFFFFF;
  --on-high: #FFFFFF;
}
```

### 5.2 Oscuro (fiel a diyorio)

```css
:root[data-theme="dark"][data-palette="mady"] {
  color-scheme: dark;

  --bg: #05050A;
  --bg-2: #0A0A14;
  --card: #101018;
  --ink: #EEF2FF;
  --muted: #8B93A7;
  --line: #2A2140;

  --brand: #A855F7;
  --brand-2: #C084FC;
  --accent: #FF7A00;
  --high: #FF5D6C;
  --info: #38E8FF;
  --pending: #B388FF;
  --ok: #39D98A;

  --soft: #171326;
  --hover: #1A1530;
  --shadow: 0 1px 0 rgba(0, 0, 0, .45);
  --shadow-lg: 0 24px 60px rgba(0, 0, 0, .65);

  --series-1: #FF7A00;
  --series-2: #FF5D6C;
  --series-3: #8A2BE2;
  --series-4: #A855F7;
  --series-5: #38E8FF;
  --series-6: #39D98A;

  --warn: var(--accent);
  --ok-bg: #0E2A1E;   --ok-fg: #6BE8A8;
  --warn-bg: #2E1B08; --warn-fg: #FFB067;
  --high-bg: #30121A; --high-fg: #FF9AA4;
  --info-bg: #082A33; --info-fg: #8DF2FF;
  --pending-bg: #1E0F33; --pending-fg: #C9A6FF;
  --pending-line: rgba(179, 136, 255, .35);
  --ia-bg: #1E0F33; --ia-fg: #C9A6FF; --ia: #B388FF;
  --brand-ring: rgba(168, 85, 247, .28);

  --brand-bg: #1A1233;   --brand-fg: #D2B3FF;
  --closed-bg: #1A1A26;  --closed-fg: #A7AEC2;
  --series-other: #8B93A7;
  --pending-tint: rgba(179, 136, 255, .08);
  --pending-tint-hover: rgba(179, 136, 255, .14);
  --pending-ring: rgba(179, 136, 255, .35);
  --ia-ring: rgba(179, 136, 255, .35);
  --backdrop: rgba(0, 0, 0, .72);
  --on-brand: #05050A;
  --on-high: #05050A;
}
```

---

## 6. Contraste verificado

Pares principales (texto normal, AA ≥ 4.5:1):

| Paleta | muted/bg | ink/card | brand/card | pill ok | pill high |
|---|---:|---:|---:|---:|---:|
| Verde claro | 5.37 | 14.65 | 5.88 | 6.43 | 5.55 |
| Verde oscuro | 7.15 | 13.42 | 7.97 | 10.05 | 8.43 |
| Azul claro | 5.34 | 15.23 | 6.42 | 6.41 | 5.72 |
| Azul oscuro | 7.58 | 13.72 | 6.78 | 10.09 | 8.34 |
| Sepia claro | 5.38 | 14.04 | 6.70 | 5.22 | 5.82 |
| Sepia oscuro | 7.29 | 12.55 | 6.74 | 8.86 | 8.36 |
| Mady claro | 6.08 | 18.13 | 7.49 | 5.63 | 6.20 |
| Mady oscuro | 6.61 | 16.93 | 4.78 | 10.03 | 8.48 |

Botones sólidos:

| Paleta | primary (on-brand) | danger (on-high) | IA/pending |
|---|---:|---:|---:|
| Verde claro | 6.00 | 4.30¹ | 4.88 |
| Verde oscuro | 9.23 | 6.24 | 7.61 |
| Azul claro | 6.59 | 4.71 | 5.49 |
| Azul oscuro | 7.83 | 6.58 | 8.41 |
| Sepia claro | 7.11 | 5.30 | 5.73 |
| Sepia oscuro | 7.87 | 5.92 | 8.48 |
| Mady claro | 7.67 | 4.69 | 7.00 |
| Mady oscuro | 5.14 | 6.81 | 7.63 |

¹ El par token `--on-high`/`--high` de Verde claro mide 4.30. Para no cambiar el
token (que también usan pills y bordes), v4 profundiza **solo el botón** en temas
claros con `color-mix(in srgb, var(--high) 88%, #000)`: el fondo renderizado es
`#B14B40` y el contraste con blanco sube a **5.32**. En oscuro no se aplica
(ahí el texto del botón es oscuro y el par ya mide 6.24).

---

## 7. Selector de apariencia (UI)

Cada opción se muestra como una tarjeta radio con:

- Nombre: **Verde**, **Azul**, **Sepia**, **Mady**.
- Descripción corta:
  - Verde: “La mesa de taller de siempre: eucalipto y petróleo.”
  - Azul: “Frío y técnico, con ámbar de señal.”
  - Sepia: “Papel de archivo, tinta cálida.”
  - Mady: “Violeta, naranja y cian del sitio de Mady.”
- Cinco muestras: fondo, tarjeta, marca, acento, urgencia.
- La tarjeta seleccionada tiene borde de marca y `aria-checked` visual; el
  radio real queda accesible (no `display:none` sin alternativa).
- Nota: “La apariencia se aplica a todo el equipo. El modo claro/oscuro se
  elige en cada navegador.”
