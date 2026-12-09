#!/usr/bin/env python3
"""
Pipeline offline de generación del directorio de cumpleañeros de CVG Alcasa.

Transforma insumos internos de RRHH (`DATA.csv` + directorios de fotos BMP provenientes de Adabas)
en dos salidas consumidas por `sitio/Empresa/CA/index.html`:
  - `data/cumpleaneros.json`: catálogo ordenado por mes/día/nombre (NO versionado en git por contener
    datos personales de la nómina).
  - `assets/img/cumpleaneros/<ficha>.jpg`: retratos recortados en formato cuadrado 1:1 y comprimidos
    como JPEG progresivo.

Uso (desde la raíz del repo; requiere Pillow: pip install pillow):
    python tools/generar_cumpleaneros.py --csv RUTA/DATA.csv \
        --fotos RUTA/FotosAdabas RUTA/FotosAdabas/FotoBmp2

Decisiones clave:
- `--fotos` admite varias carpetas en orden de prioridad: para cada ficha se usa la primera carpeta
  que contenga `<ficha>.bmp` (colocar primero la fuente de mayor resolución).
- Si `data/cumpleaneros.json` ya existe, se preservan sus campos editoriales `"titulo"` y `"mensaje"`.
- Privacidad: `DATA.csv` (codificación windows-1252, separado por `;`, columnas
  `FICHA;NOMBRES;APELLIDOS;AÑO NAC;MES NAC;DIA NAC;DPTO.;GCIA`) incluye año de nacimiento, pero este
  se descarta deliberadamente y NO se exporta al JSON (solo se publican día y mes).
"""
import argparse, datetime, json, os, sys
from PIL import Image

TITULO = "¡Feliz Cumpleaños te desea CVG Alcasa!"
MENSAJE = ("En tu día especial, te deseamos lo mejor. Tu positividad y compromiso hacen que "
           "trabajar contigo sea un placer. ¡Por otro año de grandes logros juntos!")

def limpiar(s):
    """Colapsa espacios múltiples, tabs y saltos de línea en un solo espacio."""
    return " ".join(s.split())

def leer_csv(ruta):
    """Lee y valida el padrón `DATA.csv` (cp1252, separador `;`), excluyendo el año de nacimiento.

    Omite cabeceras multilínea y registros sin ficha numérica; contabiliza aparte las filas con
    mes o día fuera de rango (1..12 y 1..31) para reporte al final del pipeline.
    """
    with open(ruta, "rb") as fh_csv:
        texto = fh_csv.read().decode("cp1252")
    filas, omitidas = [], 0
    for linea in texto.splitlines():
        p = linea.split(";")
        if len(p) < 8 or not p[0].strip().isdigit():
            continue  # cabecera (ocupa varias líneas) o línea vacía
        try:
            mes, dia = int(p[4]), int(p[5])
            # Valida calendario real usando año bisiesto (2024) para aceptar 29/02 y rechazar 31/02.
            datetime.date(2024, mes, dia)
        except ValueError:
            omitidas += 1
            continue
        # Se omite p[3] (AÑO NAC) por privacidad; solo se conservan día y mes.
        filas.append({"ficha": p[0].strip(), "nombre": limpiar(p[1] + " " + p[2]),
                      "departamento": limpiar(p[6]), "gerencia": limpiar(p[7]),
                      "dia": dia, "mes": mes})
    return filas, omitidas

def cuadrada(im):
    """Recorta la imagen de forma centrada a un cuadrado 1:1 usando el lado menor (`min(w, h)`).

    Garantiza relación de aspecto uniforme en las tarjetas y en el modal de felicitación sin deformar.
    """
    w, h = im.size
    lado = min(w, h)
    x, y = (w - lado) // 2, (h - lado) // 2
    return im.crop((x, y, x + lado, y + lado))

def parece_placeholder(im):
    """Detecta imágenes BMP «vacías» (fondo blanco con una X dibujada, típicas del respaldo FotoBmp2).

    Heurística de luminancia en escala de grises: una fotografía real tiene al menos ~22 % de píxeles
    oscuros (valor < 150), mientras que los BMP placeholder quedan por debajo del 8 %. El umbral de
    15 % separa ambos casos para descartar placeholders y dejar que el frontend muestre la silueta.
    """
    gris = im.convert("L")
    px = list(gris.getdata())
    oscuras = sum(1 for v in px if v < 150)
    return oscuras / len(px) < 0.15

def main():
    """Orquesta el pipeline completo: lectura de CSV, conversión de fotos BMP->JPG y escritura del JSON."""
    ap = argparse.ArgumentParser()
    ap.add_argument("--csv", required=True)
    ap.add_argument("--fotos", nargs="+", required=True)
    ap.add_argument("--json", default="data/cumpleaneros.json")
    ap.add_argument("--salida-fotos", default="assets/img/cumpleaneros")
    a = ap.parse_args()

    filas, omitidas = leer_csv(a.csv)
    titulo, mensaje = TITULO, MENSAJE
    # Conserva personalizaciones previas de título/mensaje si ya existía un JSON generado.
    if os.path.exists(a.json):
        with open(a.json, encoding="utf-8") as fh_prev:
            previo = json.load(fh_prev)
        titulo, mensaje = previo.get("titulo", titulo), previo.get("mensaje", mensaje)

    os.makedirs(a.salida_fotos, exist_ok=True)
    con_foto = 0
    for f in filas:
        for carpeta in a.fotos:
            origen = os.path.join(carpeta, f["ficha"] + ".bmp")
            if os.path.exists(origen):
                with Image.open(origen) as im:
                    rgb = cuadrada(im.convert("RGB"))
                    if parece_placeholder(rgb):
                        break  # BMP con solo la X dibujada: no hay foto real; se usará silueta
                    # Guarda como JPEG progresivo (calidad 82) para minimizar peso en intranet.
                    rgb.save(os.path.join(a.salida_fotos, f["ficha"] + ".jpg"),
                             "JPEG", quality=82, optimize=True, progressive=True)
                con_foto += 1
                break

    # Orden determinista por calendario anual (mes, día) y alfabéticamente por nombre.
    filas.sort(key=lambda f: (f["mes"], f["dia"], f["nombre"]))
    os.makedirs(os.path.dirname(a.json) or ".", exist_ok=True)
    # Serialización manual con un objeto por línea para facilitar inspección/diff sin inflar el archivo.
    with open(a.json, "w", encoding="utf-8", newline="\n") as fh:
        fh.write("{\n")
        fh.write('  "titulo": %s,\n' % json.dumps(titulo, ensure_ascii=False))
        fh.write('  "mensaje": %s,\n' % json.dumps(mensaje, ensure_ascii=False))
        fh.write('  "cumpleaneros": [\n')
        fh.write(",\n".join("    " + json.dumps(f, ensure_ascii=False) for f in filas))
        fh.write("\n  ]\n}\n")
    print(f"{len(filas)} trabajadores ({omitidas} filas omitidas) · {con_foto} con foto · "
          f"{len(filas) - con_foto} sin foto (usarán silueta)")

if __name__ == "__main__":
    sys.exit(main())
