<?php
// ============================================================
// dashboard.php — Painel sem login para BMP180 simulado
// Entrada simulada: potenciômetro no GPIO34 do ESP32
// Escala BMP180 simulada: 30000 a 110000 Pa
// ============================================================

$deviceId = $_GET['device'] ?? 'esp32-01';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard BMP180 Simulado — Pressão em Pa</title>
    <link rel="stylesheet" href="style.css">
    <style>
        :root {
            --bg: #f5f7fb;
            --card: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --border: #dbe3ef;
            --accent: #0f766e;
            --blue: #0369a1;
            --red: #b91c1c;
            --green: #047857;
            --yellow: #b45309;
        }
        * { box-sizing: border-box; }
        body {
            display: block;
            min-height: 100vh;
            margin: 0;
            background:
                radial-gradient(circle at 12% 12%, rgba(15,118,110,.14), transparent 28%),
                radial-gradient(circle at 88% 10%, rgba(3,105,161,.12), transparent 26%),
                var(--bg);
            color: var(--text);
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        .page {
            width: min(1220px, calc(100% - 32px));
            margin: 0 auto;
            padding: 28px 0 40px;
        }
        .hero {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 18px;
            padding: 28px;
            border-radius: 24px;
            background: linear-gradient(135deg, #0f766e, #0369a1);
            color: #fff;
            box-shadow: 0 20px 60px rgba(15, 23, 42, .18);
            overflow: hidden;
            position: relative;
        }
        .hero::after {
            content: "BMP180";
            position: absolute;
            right: 26px;
            bottom: -18px;
            font-weight: 900;
            font-size: clamp(44px, 10vw, 118px);
            opacity: .12;
            letter-spacing: -0.08em;
        }
        .hero h1 {
            margin: 0 0 8px;
            font-size: clamp(24px, 4vw, 44px);
            line-height: 1.05;
            letter-spacing: -0.04em;
        }
        .hero p {
            margin: 0;
            max-width: 820px;
            color: rgba(255,255,255,.86);
            font-size: 15px;
        }
        .status {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 999px;
            border: 1px solid rgba(255,255,255,.32);
            background: rgba(255,255,255,.14);
            font-weight: 800;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .08em;
            white-space: nowrap;
        }
        .status::before {
            content: "";
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: currentColor;
            box-shadow: 0 0 0 5px rgba(255,255,255,.16);
        }
        .status.online { color: #d1fae5; }
        .status.offline { color: #fecaca; }
        .grid {
            display: grid;
            grid-template-columns: repeat(12, 1fr);
            gap: 16px;
            margin-top: 18px;
        }
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 22px;
            box-shadow: 0 10px 32px rgba(15, 23, 42, .08);
        }
        .metric { grid-column: span 3; min-height: 150px; }
        .chart-card { grid-column: span 12; }
        .label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .10em;
        }
        .value {
            margin-top: 12px;
            font-size: clamp(28px, 4vw, 46px);
            line-height: 1;
            font-weight: 900;
            letter-spacing: -0.06em;
        }
        .sub {
            margin-top: 10px;
            color: var(--muted);
            font-size: 14px;
        }
        .bar {
            height: 14px;
            margin-top: 18px;
            background: #edf2f7;
            border: 1px solid var(--border);
            border-radius: 999px;
            overflow: hidden;
        }
        .fill {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #0369a1, #0f766e);
            transition: width .25s ease;
        }
        .led-row {
            display: flex;
            gap: 10px;
            margin-top: 16px;
            flex-wrap: wrap;
        }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 12px;
            border-radius: 999px;
            border: 1px solid var(--border);
            color: var(--muted);
            background: #f8fafc;
            font-weight: 800;
            font-size: 13px;
        }
        .dot {
            width: 10px;
            height: 10px;
            border-radius: 999px;
            background: #94a3b8;
        }
        .pill.red.on { color: var(--red); background: rgba(185,28,28,.08); border-color: rgba(185,28,28,.25); }
        .pill.green.on { color: var(--green); background: rgba(4,120,87,.08); border-color: rgba(4,120,87,.25); }
        .pill.red.on .dot { background: var(--red); }
        .pill.green.on .dot { background: var(--green); }
        .chart-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 14px;
        }
        .chart-head h2 {
            margin: 0;
            font-size: 20px;
            letter-spacing: -0.03em;
        }
        .chart-head span {
            color: var(--muted);
            font-size: 13px;
            font-weight: 800;
        }
        .chart-box {
            height: 450px;
            padding: 14px;
            border: 1px solid var(--border);
            border-radius: 18px;
            background: #f8fafc;
        }
        canvas { width: 100%; height: 100%; display: block; }
        .console {
            grid-column: span 12;
            background: #08111c;
            color: #d7f3ff;
            border-radius: 18px;
            padding: 16px;
            font-family: "JetBrains Mono", Consolas, monospace;
            font-size: 12px;
            line-height: 1.7;
            overflow-x: auto;
        }
        .muted { color: #8aa1b5; }
        @media (max-width: 980px) { .metric { grid-column: span 6; } }
        @media (max-width: 680px) {
            .hero { flex-direction: column; }
            .metric { grid-column: span 12; }
            .chart-box { height: 340px; }
        }
    </style>
</head>
<body>
    <main class="page">
        <section class="hero">
            <div>
                <h1>Pressão simulada BMP180</h1>
                <p>
                    O potenciômetro no GPIO 34 simula a faixa operacional do BMP180.
                    A leitura ADC é convertida linearmente para pressão de 30000 a 110000 Pa.
                    A lógica local aciona o LED vermelho quando P &lt; 100000 Pa e o LED verde quando P ≥ 100000 Pa.
                </p>
            </div>
            <div id="status" class="status offline">offline</div>
        </section>

        <section class="grid">
            <div class="card metric">
                <div class="label">Pressão simulada</div>
                <div class="value"><span id="pressurePaValue">0</span> Pa</div>
                <div class="sub"><span id="pressureHpaValue">0.00</span> hPa</div>
                <div class="bar"><div id="pressureFill" class="fill"></div></div>
            </div>

            <div class="card metric">
                <div class="label">Condição</div>
                <div class="value" id="conditionValue">—</div>
                <div class="sub">Limite: 100000 Pa.</div>
                <div class="led-row">
                    <span id="ledRed" class="pill red"><span class="dot"></span>Vermelho OFF</span>
                    <span id="ledGreen" class="pill green"><span class="dot"></span>Verde OFF</span>
                </div>
            </div>

            <div class="card metric">
                <div class="label">Tensão no GPIO 34</div>
                <div class="value"><span id="voltageValue">0.000</span> V</div>
                <div class="sub">Entrada analógica do potenciômetro.</div>
            </div>

            <div class="card metric">
                <div class="label">ADC bruto</div>
                <div class="value"><span id="adcValue">0</span></div>
                <div class="sub">Conversor ADC de 12 bits.</div>
            </div>

            <div class="card chart-card">
                <div class="chart-head">
                    <h2>Histórico local da pressão</h2>
                    <span>últimas 80 amostras · eixo Y fixo em 30000 a 110000 Pa</span>
                </div>
                <div class="chart-box">
                    <canvas id="pressureCanvas"></canvas>
                </div>
            </div>

            <pre id="console" class="console"><span class="muted">Aguardando dados da API...</span></pre>
        </section>
    </main>

<script>
const API_BASE = './api';
const deviceId = <?= json_encode($deviceId, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
const MAX_POINTS = 80;
const P_MIN = 30000;
const P_MAX = 110000;
const P_LIMIT = 100000;
const samples = [];

const elStatus = document.getElementById('status');
const elPressurePa = document.getElementById('pressurePaValue');
const elPressureHpa = document.getElementById('pressureHpaValue');
const elCondition = document.getElementById('conditionValue');
const elVoltage = document.getElementById('voltageValue');
const elAdc = document.getElementById('adcValue');
const elFill = document.getElementById('pressureFill');
const elLedRed = document.getElementById('ledRed');
const elLedGreen = document.getElementById('ledGreen');
const elConsole = document.getElementById('console');
const canvas = document.getElementById('pressureCanvas');
const ctx = canvas.getContext('2d');

function numberFrom(data, keys, fallback = 0) {
    for (const key of keys) {
        if (data[key] !== undefined && data[key] !== null && data[key] !== '') {
            const n = Number(data[key]);
            if (Number.isFinite(n)) return n;
        }
    }
    return fallback;
}

function resizeCanvas() {
    const rect = canvas.getBoundingClientRect();
    const dpr = window.devicePixelRatio || 1;
    canvas.width = Math.max(1, Math.floor(rect.width * dpr));
    canvas.height = Math.max(1, Math.floor(rect.height * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    drawChart();
}

function pressureToY(pressure, padT, plotH) {
    const p = Math.max(P_MIN, Math.min(P_MAX, pressure));
    return padT + plotH - ((p - P_MIN) / (P_MAX - P_MIN)) * plotH;
}

function drawChart() {
    const w = canvas.clientWidth;
    const h = canvas.clientHeight;
    const padL = 82;
    const padR = 24;
    const padT = 18;
    const padB = 42;
    const plotW = w - padL - padR;
    const plotH = h - padT - padB;

    ctx.clearRect(0, 0, w, h);
    ctx.fillStyle = '#f8fafc';
    ctx.fillRect(0, 0, w, h);

    ctx.strokeStyle = '#dbe3ef';
    ctx.lineWidth = 1;
    ctx.fillStyle = '#64748b';
    ctx.font = '12px Inter, sans-serif';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';

    for (let i = 0; i <= 8; i++) {
        const p = P_MAX - ((P_MAX - P_MIN) / 8) * i;
        const y = padT + (i / 8) * plotH;
        ctx.beginPath();
        ctx.moveTo(padL, y);
        ctx.lineTo(padL + plotW, y);
        ctx.stroke();
        ctx.fillText(Math.round(p).toLocaleString('pt-BR') + ' Pa', padL - 10, y);
    }

    const limitY = pressureToY(P_LIMIT, padT, plotH);
    ctx.strokeStyle = '#b45309';
    ctx.lineWidth = 2;
    ctx.setLineDash([7, 6]);
    ctx.beginPath();
    ctx.moveTo(padL, limitY);
    ctx.lineTo(padL + plotW, limitY);
    ctx.stroke();
    ctx.setLineDash([]);
    ctx.fillStyle = '#b45309';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'bottom';
    ctx.fillText('Limite 100000 Pa', padL + 10, limitY - 5);

    ctx.strokeStyle = '#94a3b8';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(padL, padT);
    ctx.lineTo(padL, padT + plotH);
    ctx.lineTo(padL + plotW, padT + plotH);
    ctx.stroke();

    if (samples.length === 0) return;

    ctx.strokeStyle = '#0f766e';
    ctx.lineWidth = 3;
    ctx.beginPath();

    samples.forEach((s, i) => {
        const x = padL + (samples.length === 1 ? plotW : (i / (MAX_POINTS - 1)) * plotW);
        const y = pressureToY(s.p, padT, plotH);
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    });
    ctx.stroke();

    const last = samples[samples.length - 1];
    const xLast = padL + (samples.length === 1 ? plotW : ((samples.length - 1) / (MAX_POINTS - 1)) * plotW);
    const yLast = pressureToY(last.p, padT, plotH);
    ctx.fillStyle = last.p < P_LIMIT ? '#b91c1c' : '#047857';
    ctx.beginPath();
    ctx.arc(xLast, yLast, 5, 0, Math.PI * 2);
    ctx.fill();

    ctx.fillStyle = '#0f172a';
    ctx.font = '13px Inter, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText('Amostras recebidas do servidor', padL + plotW / 2, h - 26);
}

function setOffline() {
    elStatus.textContent = 'offline';
    elStatus.className = 'status offline';
}

function updateUI(data) {
    const online = !!data.online;
    elStatus.textContent = online ? 'online' : 'offline';
    elStatus.className = online ? 'status online' : 'status offline';

    const adc = numberFrom(data, ['pressure_adc', 'adc', 'gpio34', 'pressure_raw'], 0);
    let voltage = numberFrom(data, ['pressure_voltage', 'pressure_v', 'voltage'], NaN);
    let pressurePa = numberFrom(data, ['pressure_pa', 'pressure'], NaN);

    if (!Number.isFinite(voltage)) voltage = adc * 3.3 / 4095.0;
    voltage = Math.max(0, Math.min(3.3, voltage));

    if (!Number.isFinite(pressurePa)) {
        pressurePa = P_MIN + (voltage / 3.3) * (P_MAX - P_MIN);
    }
    pressurePa = Math.max(P_MIN, Math.min(P_MAX, pressurePa));

    const pressureHpa = pressurePa / 100.0;
    const percent = ((pressurePa - P_MIN) / (P_MAX - P_MIN)) * 100.0;
    const ledRed = numberFrom(data, ['led_red'], pressurePa < P_LIMIT ? 1 : 0);
    const ledGreen = numberFrom(data, ['led_green'], pressurePa >= P_LIMIT ? 1 : 0);

    elPressurePa.textContent = Math.round(pressurePa).toLocaleString('pt-BR');
    elPressureHpa.textContent = pressureHpa.toFixed(2).replace('.', ',');
    elVoltage.textContent = voltage.toFixed(3);
    elAdc.textContent = String(Math.round(adc));
    elFill.style.width = Math.max(0, Math.min(100, percent)).toFixed(2) + '%';

    elCondition.textContent = pressurePa < P_LIMIT ? 'Baixa' : 'Normal';
    elCondition.style.color = pressurePa < P_LIMIT ? '#b91c1c' : '#047857';

    elLedRed.className = ledRed ? 'pill red on' : 'pill red';
    elLedRed.innerHTML = '<span class="dot"></span>Vermelho ' + (ledRed ? 'ON' : 'OFF');

    elLedGreen.className = ledGreen ? 'pill green on' : 'pill green';
    elLedGreen.innerHTML = '<span class="dot"></span>Verde ' + (ledGreen ? 'ON' : 'OFF');

    samples.push({ t: new Date(), p: pressurePa });
    while (samples.length > MAX_POINTS) samples.shift();

    drawChart();
    elConsole.textContent = JSON.stringify(data, null, 2);
}

async function poll() {
    try {
        const url = `${API_BASE}/device.php?device_id=${encodeURIComponent(deviceId)}&_=${Date.now()}`;
        const res = await fetch(url, { cache: 'no-store' });
        const text = await res.text();

        if (!res.ok) {
            setOffline();
            elConsole.textContent = `Erro HTTP ${res.status}\n${text}`;
            return;
        }

        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            setOffline();
            elConsole.textContent = `Resposta não é JSON válido:\n${text}`;
            return;
        }

        if (Array.isArray(data.history) && data.history.length > 0 && samples.length === 0) {
            data.history.slice(-MAX_POINTS).forEach(row => {
                let p = numberFrom(row, ['pressure_pa', 'pressure'], NaN);
                if (!Number.isFinite(p)) {
                    const v = numberFrom(row, ['pressure_voltage', 'pressure_v', 'voltage'], 0);
                    p = P_MIN + (v / 3.3) * (P_MAX - P_MIN);
                }
                samples.push({ t: new Date(row.created_at || Date.now()), p: Math.max(P_MIN, Math.min(P_MAX, p)) });
            });
        }

        updateUI(data);
    } catch (error) {
        setOffline();
        elConsole.textContent = `Falha ao consultar API:\n${error}`;
    }
}

window.addEventListener('resize', resizeCanvas);
resizeCanvas();
poll();
setInterval(poll, 2000);
</script>
</body>
</html>
