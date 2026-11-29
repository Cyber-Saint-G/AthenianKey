# Ήχος της αρχικής κινούμενης εισαγωγής (≈4.7s), συγχρονισμένος με το animation του index.html:
#   0.15–1.10  «φουουσς» καθώς γλιστράει το κλειδί
#   1.10–1.18  κλικ κλειδαριάς (το κλειδί γυρίζει)
#   1.20–1.90  χρυσές σπίθες (ψηλές καμπανίτσες) καθώς ανοίγουν τα εικονίδια
#   2.60–3.05  απαλό αντίστροφο «σουπ» καθώς μαζεύονται
#   3.05–4.70  ζεστή συγχορδία όταν εμφανίζεται το λογότυπο, καμπανίτσα στο «Key»
# Χρήση: python3 synth_opening.py <φάκελος εξόδου>  →  opening.wav (μετά: ffmpeg → opening.mp3)
import numpy as np, sys, importlib.util, os
spec = importlib.util.spec_from_file_location("sw", os.path.join(os.path.dirname(__file__), "synth_switch.py"))
SR = 44100
src = open(spec.origin, encoding="utf-8").read().split("# ── Σύντομοι ήχοι")[0]   # μόνο οι βοηθητικές συναρτήσεις
ns = {}; exec(src, ns)
rhodes, bell, reverb, save = ns["rhodes"], ns["bell"], ns["reverb"], ns["save"]

TOTAL = 4.7
rng = np.random.default_rng(7)
mix = np.zeros((int(TOTAL * SR), 2))

def put(sig, at):
    i = int(at * SR); mix[i:i + len(sig)] += sig[: len(mix) - i]

def sweep(t0, t1, f0, f1, amp, peak_at=.7, q=.18):
    """Φιλτραρισμένος θόρυβος με κινούμενη συχνότητα (whoosh)."""
    n = int((t1 - t0) * SR); x = rng.standard_normal(n)
    fc = f0 * (f1 / f0) ** np.linspace(0, 1, n)
    y = np.zeros(n); lp1 = lp2 = 0.0
    a = 1 - np.exp(-2 * np.pi * fc / SR)
    for i in range(n):                                   # δύο one-pole → band-ish
        lp1 += a[i] * (x[i] - lp1); lp2 += a[i] * q * (lp1 - lp2)
        y[i] = lp1 - lp2
    p = np.linspace(0, 1, n)
    e = np.where(p < peak_at, (p / peak_at) ** 2, ((1 - p) / (1 - peak_at)) ** 1.5)
    y *= e * amp
    pan = np.linspace(.25, .6, n)
    return np.stack([y * np.cos(pan * np.pi / 2), y * np.sin(pan * np.pi / 2)], 1)

def tick(f, amp):
    n = int(.06 * SR); t = np.arange(n) / SR
    y = (np.sin(2 * np.pi * f * t) * .6 + rng.standard_normal(n) * .25) * np.exp(-t / .008)
    return np.stack([y, y], 1) * amp

# 1. γλίστρημα κλειδιού
put(sweep(0.15, 1.12, 300, 2600, .55, peak_at=.78), 0.15)
# 2. κλικ κλειδαριάς (δύο μικρά «τικ»)
put(tick(2100, .55), 1.10); put(tick(1500, .45), 1.17)
put(rhodes(146.83, .5, .12, .35), 1.10)                  # μαλακό «θαμπ» από κάτω (Ρε3)
# 3. χρυσές σπίθες: Ρε ματζόρε πεντατονική, ψηλά
spark = [1174.66, 1318.51, 1479.98, 1760.0, 1975.53, 2349.32, 1760.0]
for k, f in enumerate(spark):
    s = bell(f, .9, .22, .16 if k < 6 else .12)
    pan = rng.uniform(.2, .8); s = s * np.array([np.cos(pan * np.pi / 2), np.sin(pan * np.pi / 2)]) * 1.4
    put(s, 1.20 + k * .075 + rng.uniform(-.012, .012))
# 4. μάζεμα
put(sweep(2.58, 3.06, 2400, 500, .32, peak_at=.85), 2.58)
# 5. λογότυπο: Ρε maj9 (Ρε4 Φα#4 Λα4 Μι5) + καμπανίτσα Ρε6 στο «Key»
for f, dt, a in [(293.66, 0, .55), (369.99, .025, .45), (440.0, .05, .42), (659.25, .075, .32)]:
    put(rhodes(f, 1.65, .55, a), 3.06 + dt)
put(rhodes(146.83, 1.6, .7, .30), 3.06)
put(bell(1174.66, 1.3, .45, .22), 3.36)

mix = reverb(mix, rt=2.2, wet=.30)
fade = int(.5 * SR); mix[-fade:] *= np.linspace(1, 0, fade)[:, None] ** 2
mix = mix / np.abs(mix).max() * .85
save(os.path.join(sys.argv[1], "opening.wav"), mix)
print("ok")
