#!/usr/bin/env python3
"""
Narración de un vídeo: lee videos/<nombre>/guion.json, genera la voz de cada frase y calcula la línea de tiempo que
usa scripts/video-render.js.

    python3 scripts/video-voz.py videos/osmosis-inversa

Dos motores, según el guion:
  - "motor": "voicestudio" (el bueno): VoiceStudio en este equipo con el motor VoxCPM2 (Apache-2.0, uso comercial).
    "voz" debe ser un perfil CLONADO de VoiceStudio (de una muestra aprobada): un perfil «diseñado» inventa una voz
    distinta en cada frase. Sin "instruccion" la voz copia el tono y el acento de la muestra (lo más estable).
    Necesita unos 15 GB de memoria libre: con otros programas pesados abiertos no arranca (ver hay_memoria).
    Con "muestra" y "muestra_texto" en el guion usa antes la versión ligera del mismo modelo (ver ligero): 4 GB.
    La voz copia el tono de la muestra: para narrar, narrador-5-sereno.wav. Las frases que salen muy expresivas se
    repiten solas (SERENA, TOMAS).
    "velocidad" (<1 más despacio) y "pausa_frases" (segundos entre frases). Lento en CPU: ~5 min por frase.
  - Piper (por defecto, sin "motor"): pip install piper-tts soundfile y, en var/videos/modelos/, la voz
    es_ES-sharvard-medium (de huggingface.co/rhasspy/piper-voices; CC BY 3.0: se cita en la página del vídeo).
Las dos necesitan numpy y soundfile.
Escribe en var/videos/<nombre>/: voz.wav (narración completa) y linea.json (inicio y fin de cada escena y frase).
Las frases ya generadas se reutilizan (caché por texto y ajustes de voz).

Cómo escribir el guion para que suene natural:
  - Coma tras conectores («Por eso, …», «Así, …»): la voz hace una pausa real en cada coma.
  - « | » marca una pausa de respiración que no sale en los subtítulos. Solo entre trozos largos: un trozo corto
    suelto («… | de vez en cuando») suena a frase nueva.
  - Una frase puede ser {"texto": "lo que se lee en pantalla", "voz": "lo que se pronuncia"} para corregir palabras
    que la voz lee mal (siglas, dominios, marcas).
  - El dominio, «aguasincal punto es», sin coma delante: con coma, la voz lo separa y lo remarca.
"""
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile

import numpy as np
import soundfile as sf

ENTRADA = 0.5      # silencio al empezar cada escena
ENTRE_FRASES = 0.4
FINAL = 0.9        # silencio al acabar cada escena (deja ver la animación)
PAUSA = "|"        # pausa de respiración: se pronuncia como una coma y no aparece en los subtítulos
VERSION = 3        # cambia la caché de frases cuando cambia la forma de generar la voz
MUESTRA = "var/videos/voces/narrador-5-espana-es.wav"  # la del perfil de VoiceStudio; más animada que la «sereno»
SERENA = 14        # semitonos que puede recorrer el tono en una frase; por encima suena entusiasmada
TOMAS = 3          # intentos por frase si sale demasiado expresiva: se queda la más tranquila
SEMILLA = 1


def main() -> None:
    carpeta = sys.argv[1].rstrip("/")
    nombre = os.path.basename(carpeta)
    raiz = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    guion = json.load(open(os.path.join(carpeta, "guion.json"), encoding="utf-8"))
    trabajo = os.path.join(raiz, "var", "videos", nombre)
    cache = os.path.join(raiz, "var", "videos", "cache")
    modelos = os.environ.get("VOCES_DIR", os.path.join(raiz, "var", "videos", "modelos"))
    os.makedirs(trabajo, exist_ok=True)
    os.makedirs(cache, exist_ok=True)

    if guion.get("motor") == "voicestudio":
        ajustes = {
            "motor": "voicestudio",
            "voz": guion["voz"],                          # perfil de VoiceStudio (id o nombre)
            "instruccion": guion.get("instruccion", ""),  # acento y tono, p. ej. «acento castellano de Madrid»
            "semilla": guion.get("semilla"),
            "velocidad": guion.get("velocidad"),
        }
        if guion.get("muestra", MUESTRA) != MUESTRA:
            ajustes["muestra"] = guion["muestra"]
    else:
        ajustes = piper_ajustes(guion)
    entre_frases = float(guion.get("pausa_frases", ENTRE_FRASES))
    if ajustes.get("motor") == "voicestudio":
        faltan = {}
        for escena in guion["escenas"]:
            for frase in escena["frases"]:
                dicho = frase if isinstance(frase, str) else frase.get("voz", frase["texto"])
                wav = os.path.join(cache, clave_frase(ajustes, dicho) + ".wav")
                if not os.path.exists(wav):
                    faltan[dicho] = wav
        if faltan:
            ligero(faltan, guion, raiz)
    voz = None
    sr = None
    t, pistas, escenas = 0.0, [], []
    for escena in guion["escenas"]:
        inicio = t
        t += ENTRADA
        frases = []
        for frase in escena["frases"]:
            texto, dicho = (frase, frase) if isinstance(frase, str) else (frase["texto"], frase.get("voz", frase["texto"]))
            texto = re.sub(r"\s*\|\s*", " ", texto).strip()
            wav = os.path.join(cache, clave_frase(ajustes, dicho) + ".wav")
            if not os.path.exists(wav):
                if ajustes.get("motor") == "voicestudio":
                    audio, sr_frase = voicestudio(dicho, ajustes, wav)
                else:
                    if voz is None:
                        from piper import PiperVoice
                        voz = PiperVoice.load(os.path.join(modelos, ajustes["voz"] + ".onnx"))
                    audio, sr_frase = hablar(voz, dicho, ajustes)
                sf.write(wav, recortar(audio, sr_frase), sr_frase)
                print(f"  {texto[:70]}", flush=True)
            audio, sr_frase = sf.read(wav, dtype="float32")
            if audio.ndim > 1:
                audio = audio.mean(axis=1)
            if sr is None:
                sr = sr_frase
            duracion = len(audio) / sr
            frases.append({"texto": texto, "inicio": round(t, 3), "fin": round(t + duracion, 3)})
            pistas.append((t, audio))
            t += duracion + entre_frases
        t += FINAL - entre_frases
        escenas.append({"id": escena["id"], "inicio": round(inicio, 3), "fin": round(t, 3), "frases": frases})

    tope = float(np.median([volumen(audio, sr) for _, audio in pistas])) + 1
    total = np.zeros(int(t * sr) + sr, dtype=np.float32)
    for inicio, audio in pistas:
        i = int(inicio * sr)
        total[i:i + len(audio)] += audio * 10 ** (min(0, tope - volumen(audio, sr)) / 20)  # las que suenan más fuerte, se bajan
    sf.write(os.path.join(trabajo, "voz.wav"), total[: int(t * sr)], sr)
    linea = {"duracion": round(t, 3), "escenas": escenas}
    json.dump(linea, open(os.path.join(trabajo, "linea.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    print(f"{nombre}: {t:.1f} s, {sum(len(e['frases']) for e in escenas)} frases → {trabajo}")


def volumen(audio: np.ndarray, sr: int) -> float:
    """Volumen de una frase en dB, sin contar los silencios. Igualar solo el pico deja unas frases más fuertes que otras."""
    tramo = sr // 50
    energia = (audio[: len(audio) // tramo * tramo].reshape(-1, tramo) ** 2).mean(axis=1)
    return float(10 * np.log10(energia[energia > energia.max() * 10 ** -2.5].mean() + 1e-12))


def clave_frase(ajustes: dict, dicho: str) -> str:
    return hashlib.sha1(json.dumps([VERSION, ajustes, dicho], sort_keys=True).encode()).hexdigest()[:16]


def ligero(frases: dict, guion: dict, raiz: str) -> None:
    """
    Las mismas frases con el mismo modelo (VoxCPM2) comprimido a 8 bits en audio.cpp: 4 GB de memoria en vez de 14 y menos
    de un minuto por frase. Comparado el 25-12-2026 con las frases aprobadas: misma voz y mismo tono; la velocidad se
    ajusta después. Si no está instalado o el guion no trae la muestra, sigue VoiceStudio.
    """
    base = os.path.join(os.path.expanduser("~"), "Herramientas", "voces")
    cli = os.environ.get("VOXCPM2_CLI", os.path.join(base, "audiocpp", "bin", "audiocpp_cli.exe"))
    modelo = os.environ.get("VOXCPM2_GGUF", os.path.join(base, "modelos", "voxcpm2-q8_0.gguf"))
    muestra = os.path.join(raiz, guion.get("muestra", ""))
    if not (guion.get("muestra_texto") and os.path.isfile(muestra) and os.path.isfile(cli) and os.path.isfile(modelo)):
        if guion.get("muestra", MUESTRA) != MUESTRA:
            sys.exit(f"Falta la versión ligera de la voz o la muestra {muestra}: VoiceStudio la leería con otro tono.")
        return
    hay_memoria(5)
    mejor = {}
    pendientes = list(frases)
    with tempfile.TemporaryDirectory() as tmp:
        for toma in range(TOMAS):
            lista = os.path.join(tmp, "frases.txt")
            with open(lista, "w", encoding="utf-8", newline="\n") as f:
                f.write("\n".join(re.sub(r"\s*\|\s*", ", ", d) for d in pendientes) + "\n")
            subprocess.run([cli, "--task", "clon", "--family", "voxcpm2", "--model", modelo, "--backend", "cpu", "--seed", str(SEMILLA + toma),
                            "--threads", os.environ.get("VOXCPM2_HILOS", "4"), "--voice-ref", muestra, "--reference-text", guion["muestra_texto"],
                            "--request-option", "ultimate_clone=true", "--batch-text-file", lista, "--out-dir", tmp],
                           check=True, stdout=subprocess.DEVNULL)
            for i, dicho in enumerate(pendientes, 1):
                lento = os.path.join(tmp, "lento.wav")
                subprocess.run(["ffmpeg", "-y", "-loglevel", "error", "-i", os.path.join(tmp, f"line_{i}.wav"),
                                "-af", f"atempo={float(guion.get('velocidad') or 1)}", lento], check=True)
                audio, sr = sf.read(lento, dtype="float32")
                audio = recortar(audio, sr)
                audio *= 10 ** (-2 / 20) / max(1e-6, float(np.abs(audio).max()))  # pico a -2 dB, como VoiceStudio
                salto = recorrido(audio, sr)
                if dicho not in mejor or salto < mejor[dicho]:
                    mejor[dicho] = salto
                    sf.write(frases[dicho], audio, sr)
                print(f"  toma {toma + 1}, {salto:4.1f} semitonos: {dicho[:70]}", flush=True)
            pendientes = [d for d in pendientes if mejor[d] > SERENA]
            if not pendientes:
                break
    for dicho in pendientes:
        print(f"  ojo, sigue muy expresiva ({mejor[dicho]:.1f} semitonos): {dicho[:70]}", flush=True)


def recorrido(audio: np.ndarray, sr: int) -> float:
    """Cuánto sube y baja el tono en una frase, en semitonos (percentiles 5 a 95). Más alto = más entusiasmo."""
    paso = sr // 16000
    x = np.convolve(audio, np.ones(paso) / paso, "same")[::paso]
    n, salto = 640, 160
    fuerza = np.array([np.sqrt((x[i:i + n] ** 2).mean()) for i in range(0, len(x) - n - 270, salto)])
    tonos = []
    for i in np.where(fuerza > fuerza.max() * 0.06)[0] * salto:
        tramo, s = x[i:i + n + 270], x[i:i + n]
        energia = np.sqrt((s ** 2).sum() * np.convolve(tramo ** 2, np.ones(n), "valid")[:267] + 1e-12)
        r = (np.correlate(tramo, s, "valid")[:267] / energia)[40:]
        k = int(r.argmax())
        cumbres = [j for j in range(1, len(r) - 1) if r[j] > 0.9 * r[k] and r[j] >= r[j - 1] and r[j] >= r[j + 1]]
        if r[k] > 0.6:
            tonos.append(16000 / ((cumbres[0] if cumbres else k) + 40))
    if len(tonos) < 5:
        return 0.0
    st = 12 * np.log2(np.array(tonos) / np.median(tonos))
    st = st[np.abs(st) < 11]  # fuera, los errores de octava
    return float(np.percentile(st, 95) - np.percentile(st, 5))


def hay_memoria(minimo: float = 15) -> None:
    """
    VoxCPM2 pide unos 14 GB al cargarse. Si no los hay, Windows los saca del disco del sistema hasta llenarlo y los
    demás programas empiezan a fallar (pasó el 24-12-2026): mejor no empezar.
    """
    if sys.platform != "win32":
        return
    import ctypes

    class Estado(ctypes.Structure):
        _fields_ = [("tam", ctypes.c_ulong), ("uso", ctypes.c_ulong)] + [
            (n, ctypes.c_ulonglong) for n in ("ram", "ram_libre", "total", "total_libre", "virtual", "virtual_libre", "ext")]

    e = Estado(tam=ctypes.sizeof(Estado))
    ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(e))
    libre, disco = e.total_libre / 2**30, shutil.disk_usage(os.environ.get("SystemDrive", "C:") + "\\").free / 2**30
    if libre < minimo or disco < 8:
        sys.exit(f"No hay memoria para la voz: quedan {libre:.1f} GB (hacen falta {minimo:g}) y {disco:.1f} GB de disco (hacen "
                 "falta 8). Cierra los programas pesados y vuelve a lanzarlo: las frases ya hechas se reutilizan.")


def voicestudio(texto: str, ajustes: dict, destino: str):
    """
    Genera la frase con VoiceStudio (motor VoxCPM2, licencia Apache-2.0, apto para uso comercial; en CPU tarda unos
    4–6 minutos por frase). La app VoiceStudio debe estar instalada; su programa de terminal arranca el servidor solo.
    «|» se lee como una coma.
    """
    hay_memoria()
    cli = os.environ.get("VOICESTUDIO_CLI") or shutil.which("voicestudio") or os.path.join(
        os.environ.get("LOCALAPPDATA", ""), "Programs", "VoiceStudio", "resources", "cli", "voicestudio.exe")
    orden = [cli, "speak", "--voice", ajustes["voz"], "--engine", "voxcpm2", "--language", "Spanish",
             "-o", destino, "--overwrite", "--timeout", "1800"]
    if ajustes.get("instruccion"):
        orden += ["--instruct", ajustes["instruccion"]]
    if ajustes.get("semilla") is not None:
        orden += ["--seed", str(ajustes["semilla"])]
    if ajustes.get("velocidad"):
        orden += ["--speed", str(ajustes["velocidad"])]
    subprocess.run(orden + [re.sub(r"\s*\|\s*", ", ", texto)], check=True, stdout=subprocess.DEVNULL)
    audio, sr = sf.read(destino, dtype="float32")
    return (audio.mean(axis=1) if audio.ndim > 1 else audio), sr


def piper_ajustes(guion: dict) -> dict:
    return {
        "voz": guion.get("voz", "es_ES-sharvard-medium"),
        "hablante": int(guion.get("hablante", 0)),
        "lentitud": float(guion.get("lentitud", 1.0)),   # >1 más despacio
        "ritmo": guion.get("ritmo"),                     # variación de la duración de los sonidos (None = la del modelo)
        "enlace": bool(guion.get("enlace", True)),
        "pausa_coma": float(guion.get("pausa_coma", 0.22)),
    }


def hablar(voz, texto: str, ajustes: dict):
    """
    Genera la frase con una pausa real tras cada coma: se corta justo después de la coma (que se queda al final del
    trozo, así la entonación queda en suspenso y no suena a punto final) y se añade un silencio.
    """
    from piper import SynthesisConfig
    sr = voz.config.sample_rate
    config = SynthesisConfig(speaker_id=ajustes["hablante"], length_scale=ajustes["lentitud"], noise_w_scale=ajustes["ritmo"])
    texto = pronunciacion(re.sub(r"\s*\|\s*", ", ", texto))
    silencio = np.zeros(int(ajustes["pausa_coma"] * sr), dtype=np.float32)
    trozos = []
    for fonemas in voz.phonemize(texto):
        partes, actual = [], []
        for f in fonemas:
            actual.append(f)
            if f in ",;:":
                partes.append(actual)
                actual = []
        if any(f.strip() for f in actual):
            partes.append(actual)
        for i, parte in enumerate(partes):
            parte = atonas(parte)
            parte = enlazar(parte) if ajustes["enlace"] else parte
            while parte and parte[0] == " ":
                parte = parte[1:]
            trozos.append(voz.phoneme_ids_to_audio(voz.phonemes_to_ids(parte), config))
            if i < len(partes) - 1:
                trozos.append(silencio)
    return np.concatenate(trozos), sr


def pronunciacion(texto: str) -> str:
    """
    Arreglos de pronunciación del programa que convierte el texto en sonidos (espeak), que lee mal la «ü»:
    «desagüe» sonaba «desa-gu-É». Escrito «desagwe» suena bien («desá-güe»).
    """
    return re.sub(r"g[üÜ]([eiéí])", r"gw\1", texto)


def atonas(fonemas: list) -> list:
    """El artículo «un» va sin acento: «funciona un descalcificador», no «funciona ÚN descalcificador»."""
    return list(re.sub(r"(^|\s)ˈu([nmŋ])(?=\s)", r"\1u\2", "".join(fonemas)))


def enlazar(fonemas: list) -> list:
    """
    Une la consonante final de una palabra con la vocal tónica de la siguiente, como se habla en español
    («el agua» → e-la-gua). Solo ante vocal tónica: con palabras átonas («vez en cuando») suena peor.
    """
    return list(re.sub(r"(?<=[^aeiou\s,.;:¿?¡!]) (?=ˈ[aeiou])", "", "".join(fonemas)))


def recortar(audio: np.ndarray, sr: int) -> np.ndarray:
    """Quita el silencio del principio y del final para que los tiempos de cada frase sean exactos."""
    voz = np.where(np.abs(audio) > 0.01)[0]
    if len(voz) == 0:
        return audio
    margen = int(0.04 * sr)
    return audio[max(0, voz[0] - margen): voz[-1] + margen]


if __name__ == "__main__":
    main()
