<?php

declare(strict_types=1);
session_start();

/* ESTRUCTURAS: NODO + LL */
class Node
{
    public mixed $value;
    public ?Node $next;
    public function __construct(mixed $value, ?Node $next = null)
    {
        $this->value = $value;
        $this->next = $next;
    }
}

class LinkedList
{
    private ?Node $head = null;
    private ?Node $tail = null;

    public function isEmpty(): bool
    {
        return $this->head === null;
    }

    public function prepend(mixed $value): void
    { // O(1)
        $node = new Node($value, $this->head);
        $this->head = $node;
        if ($this->tail === null) $this->tail = $node;
    }

    public function append(mixed $value): void
    { // O(1) con tail
        $node = new Node($value);
        if ($this->head === null) {
            $this->head = $this->tail = $node;
            return;
        }
        $this->tail->next = $node;
        $this->tail = $node;
    }

    public function popFront(): mixed
    { // O(1)
        if ($this->head === null) throw new UnderflowException("Lista vacía");
        $value = $this->head->value;
        $this->head = $this->head->next;
        if ($this->head === null) $this->tail = null;
        return $value;
    }

    /** Ver el primer elemento sin removerlo (O(1)) */
    public function peekFront(): mixed
    {
        if ($this->head === null) throw new UnderflowException("Lista vacía");
        return $this->head->value;
    }

    public function toArray(): array
    {
        $out = [];
        for ($cur = $this->head; $cur !== null; $cur = $cur->next) $out[] = $cur->value;
        return $out;
    }
}

/* COLA FIFO y PILA LIFO */
class QueueLL
{
    private LinkedList $list;
    public function __construct()
    {
        $this->list = new LinkedList();
    }
    public function enqueue(mixed $item): void
    {
        $this->list->append($item);
    }
    public function dequeue(): mixed
    {
        return $this->list->popFront();
    }

    /** Ver el frente sin desencolar (O(1)) */
    public function front(): mixed
    {
        return $this->list->peekFront();
    }
    public function isEmpty(): bool
    {
        return $this->list->isEmpty();
    }
    public function toArray(): array
    {
        return $this->list->toArray();
    }
}

class StackLL
{
    private LinkedList $list;
    public function __construct()
    {
        $this->list = new LinkedList();
    }
    public function push(mixed $item): void
    {
        $this->list->prepend($item);
    } // top=head
    public function pop(): mixed
    {
        return $this->list->popFront();
    }

    /** Ver el tope sin hacer pop (O(1)) */
    public function peek(): mixed
    {
        return $this->list->peekFront();
    }
    public function isEmpty(): bool
    {
        return $this->list->isEmpty();
    }
    public function toArray(): array
    {
        return $this->list->toArray();
    } // top primero
}

/* 
 *  MENSAJE con SU PROPIA LL (historial)
 *  */
class Message
{
    public string $id;
    public string $type; // normal|critical
    public int $stars;
    public bool $recommends;
    public string $text;
    public string $imageUrl;
    public LinkedList $history; // <- cada elemento guarda su LL

    public function __construct(string $type, int $stars, bool $recommends, string $text, string $imageUrl)
    {
        $this->id = bin2hex(random_bytes(4));
        $this->type = $type;
        $this->stars = $stars;
        $this->recommends = $recommends;
        $this->text = $text;
        $this->imageUrl = $imageUrl;
        $this->history = new LinkedList();
        $this->addHistory("CREADO");
    }

    public function addHistory(string $event): void
    {
        // append para mantener orden cronológico
        $this->history->append(date("Y-m-d H:i:s") . " — " . $event);
    }
}

/* 
 *  Estado en sesión
 *  */
if (!isset($_SESSION['normalQueue'])) $_SESSION['normalQueue'] = serialize(new QueueLL());
if (!isset($_SESSION['criticalStack'])) $_SESSION['criticalStack'] = serialize(new StackLL());
if (!isset($_SESSION['lastAction'])) $_SESSION['lastAction'] = "Sin acciones aún.";
if (!isset($_SESSION['highlightId'])) $_SESSION['highlightId'] = null;

$normalQueue = unserialize($_SESSION['normalQueue'], ['allowed_classes' => true]);
$criticalStack = unserialize($_SESSION['criticalStack'], ['allowed_classes' => true]);

/* Reglas simples de clasificación  */
function classify(int $stars, bool $recommends, string $text): string
{
    $badKeywords = ["queja", "malo", "grosero", "fraude", "amenaza", "no vino", "cobro mal", "me cobraron mal", "robo"];
    $t = mb_strtolower($text);
    foreach ($badKeywords as $k) {
        if (str_contains($t, $k)) return "critical";
    }
    if ($stars <= 2 || $recommends === false) return "critical";
    return "normal";
}

function safe(bool $cond, string $a, string $b): string
{
    return $cond ? $a : $b;
}

/* 
 *  Acciones (encolar, desencolar, push, pop, peek)
 *  */
$action = $_POST['action'] ?? null;

try {
    if ($action === "add") {
        $stars = max(1, min(5, (int)($_POST['stars'] ?? 5)));
        $recommends = (($_POST['recommends'] ?? "yes") === "yes");
        $text = trim((string)($_POST['text'] ?? ""));
        if ($text === "") $text = "Sin comentario";

        // Imagen demo (puedes reemplazar por tus assets)
        $img = trim((string)($_POST['imageUrl'] ?? ""));
        if ($img === "") {
            // placeholder ligero (data url svg)
            $label = urlencode($stars . "⭐");
            $img = "data:image/svg+xml;utf8," . rawurlencode(
                "<svg xmlns='http://www.w3.org/2000/svg' width='640' height='360'>
                    <rect width='100%' height='100%' fill='#f4f4f5'/>
                    <text x='50%' y='50%' dominant-baseline='middle' text-anchor='middle'
                          font-family='Arial' font-size='72' fill='#111827'>{$stars}★</text>
                 </svg>"
            );
        }
        
        $stars = max(1, min(5, (int)($_POST['stars'] ?? 5)));
        $recommends = (($_POST['recommends'] ?? "yes") === "yes");
        $text = trim((string)($_POST['text'] ?? ""));
        if ($text === "") $text = "Sin comentario";
        $type = classify($stars, $recommends, $text);

        $msg = new Message($type, $stars, $recommends, $text, $img);
        $msg->addHistory("CLASIFICADO COMO: " . strtoupper($type));

        if ($type === "critical") {
            $criticalStack->push($msg);
            $_SESSION['lastAction'] = "Push (PILA) — mensaje CRÍTICO #{$msg->id}";
            $_SESSION['highlightId'] = $msg->id;
        } else {
            $normalQueue->enqueue($msg);
            $_SESSION['lastAction'] = "Enqueue (COLA) — mensaje NORMAL #{$msg->id}";
            $_SESSION['highlightId'] = $msg->id;
        }
    }

    if ($action === "front") {
        if ($normalQueue->isEmpty()) {
            $_SESSION['lastAction'] = "Front (COLA) — cola vacía.";
            $_SESSION['highlightId'] = null;
        } else {
            /** @var Message $msg */
            $msg = $normalQueue->front();
            $msg->addHistory("FRONT (VISTO SIN DESENCOLAR)");
            $_SESSION['lastAction'] = "Front (COLA) — viendo NORMAL #{$msg->id} (sin desencolar)";
            $_SESSION['highlightId'] = $msg->id;
        }
    }

    if ($action === "peek") {
        if ($criticalStack->isEmpty()) {
            $_SESSION['lastAction'] = "Peek (PILA) — pila vacía.";
            $_SESSION['highlightId'] = null;
        } else {
            /** @var Message $msg */
            $msg = $criticalStack->peek();
            $msg->addHistory("PEEK (VISTO SIN POP)");
            $_SESSION['lastAction'] = "Peek (PILA) — viendo CRÍTICO #{$msg->id} (sin pop)";
            $_SESSION['highlightId'] = $msg->id;
        }
    }

    if ($action === "dequeue") {
        if ($normalQueue->isEmpty()) {
            $_SESSION['lastAction'] = "Dequeue (COLA) — no hay mensajes normales.";
            $_SESSION['highlightId'] = null;
        } else {
            /** @var Message $msg */
            $msg = $normalQueue->dequeue();
            $msg->addHistory("DESENCOLADO (ATENDIDO)");
            $_SESSION['lastAction'] = "Dequeue (COLA) — atendido NORMAL #{$msg->id}";
            $_SESSION['highlightId'] = null;
        }
    }

    if ($action === "pop") {
        if ($criticalStack->isEmpty()) {
            $_SESSION['lastAction'] = "Pop (PILA) — no hay mensajes críticos.";
            $_SESSION['highlightId'] = null;
        } else {
            /** @var Message $msg */
            $msg = $criticalStack->pop();
            $msg->addHistory("POP (ATENDIDO / ESCALADO)");
            $_SESSION['lastAction'] = "Pop (PILA) — atendido CRÍTICO #{$msg->id}";
            $_SESSION['highlightId'] = null;
        }
    }

    if ($action === "reset") {
        $normalQueue = new QueueLL();
        $criticalStack = new StackLL();
        $_SESSION['lastAction'] = "Reset — estructuras reiniciadas.";
        $_SESSION['highlightId'] = null;
    }
} catch (Throwable $e) {
    $_SESSION['lastAction'] = "ERROR: " . $e->getMessage();
}

/* Persistir */
$_SESSION['normalQueue'] = serialize($normalQueue);
$_SESSION['criticalStack'] = serialize($criticalStack);

/* Para render */
$normalItems = $normalQueue->toArray();        // FIFO: primero es front
$criticalItems = $criticalStack->toArray();    // LIFO: primero es top

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Demo — Cola/Pila + Carrusel + Lista Ligada por Mensaje</title>
    <style>
        :root {
            color-scheme: light;
        }

        body {
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial;
            margin: 0;
            background: #0b1220;
            color: #e5e7eb;
        }

        header {
            padding: 16px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, .08);
            background: rgba(0, 0, 0, .2);
            position: sticky;
            top: 0;
            backdrop-filter: blur(10px);
        }

        h1 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            letter-spacing: .2px;
        }

        .sub {
            margin-top: 6px;
            font-size: 12px;
            opacity: .85;
        }

        main {
            padding: 20px;
            display: grid;
            grid-template-columns: 360px 1fr;
            gap: 16px;
            align-items: start;
        }

        .card {
            background: rgba(255, 255, 255, .06);
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 16px;
            padding: 14px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .25);
            min-width: 0;
        }

        .row {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        label {
            font-size: 12px;
            opacity: .9;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 10px;
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, .12);
            background: rgba(0, 0, 0, .25);
            color: #e5e7eb;
            outline: none;
        }

        textarea {
            min-height: 90px;
            resize: vertical;
        }

        .btns {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }

        button {
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, .12);
            background: rgba(255, 255, 255, .08);
            color: #e5e7eb;
            padding: 10px 12px;
            border-radius: 12px;
            font-weight: 600;
        }

        button:hover {
            background: rgba(255, 255, 255, .14);
        }

        .pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 10px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, .12);
            background: rgba(0, 0, 0, .25);
            font-size: 12px;
        }

        .grid {
            display: grid;
            gap: 16px;
        }

        .sectionTitle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .sectionTitle h2 {
            margin: 0;
            font-size: 14px;
        }

        .muted {
            font-size: 12px;
            opacity: .8;
        }

        .carouselWrap {
            position: relative;
            min-width: 0;
        }

        .carousel {
            width: 100%;
            max-width: 100%;
            display: flex;
            gap: 12px;
            overflow-x: auto;
            overflow-y: hidden;
            scroll-snap-type: x mandatory;
            padding: 6px 2px 10px 2px;
            box-sizing: border-box;
        }

        .carousel::-webkit-scrollbar {
            height: 10px;
        }

        .carousel::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, .12);
            border-radius: 999px;
        }

        .item {
            flex: 0 0 320px;
            max-width: 320px;
            scroll-snap-align: start;
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, .10);
            background: rgba(0, 0, 0, .25);
            overflow: hidden;
        }

        .itemTop {
            padding: 10px 12px;
            display: flex;
            justify-content: space-between;
            gap: 10px;
            align-items: center;
            border-bottom: 1px solid rgba(255, 255, 255, .08);
        }

        .tag {
            font-size: 11px;
            padding: 4px 8px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, .14);
            background: rgba(255, 255, 255, .06);
        }

        .tag.critical {
            border-color: rgba(239, 68, 68, .45);
            background: rgba(239, 68, 68, .10);
        }

        .tag.normal {
            border-color: rgba(34, 197, 94, .45);
            background: rgba(34, 197, 94, .10);
        }

        .img {
            width: 100%;
            aspect-ratio: 16/9;
            display: block;
            object-fit: cover;
            background: #111827;
        }

        .itemBody {
            padding: 12px;
        }

        .comment {
            font-size: 13px;
            line-height: 1.3;
            margin: 0 0 10px 0;
        }

        .meta {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .meta span {
            font-size: 12px;
            opacity: .9;
        }

        .history {
            margin-top: 10px;
            padding: 10px;
            border-radius: 14px;
            border: 1px solid rgba(255, 255, 255, .10);
            background: rgba(255, 255, 255, .04);
        }

        .historyTitle {
            font-size: 12px;
            opacity: .85;
            margin-bottom: 6px;
        }

        .history ul {
            margin: 0;
            padding-left: 18px;
        }

        .history li {
            font-size: 11px;
            opacity: .9;
            margin: 4px 0;
        }

        .highlightTop {
            outline: 2px solid rgba(250, 204, 21, .65);
            box-shadow: 0 0 0 6px rgba(250, 204, 21, .08);
        }

        .controls {
            display: flex;
            gap: 8px;
        }

        .navBtn {
            padding: 8px 10px;
            border-radius: 12px;
        }

        /* El contenedor del carrusel debe poder encogerse */
        .card {
            min-width: 0;
        }

        .carouselWrap {
            min-width: 0;
        }

        /* Carrusel: viewport fijo (ancho del contenedor) */
        .carousel {
            width: 100%;
            max-width: 100%;
            display: flex;
            gap: 12px;
            overflow-x: auto;
            overflow-y: hidden;
            scroll-snap-type: x mandatory;
            padding: 6px 2px 10px 2px;

            /* evita que el contenido expanda el layout */
            box-sizing: border-box;
        }

        /* Cada slide NO debe encoger, para que el scroll funcione */
        .item {
            flex: 0 0 320px;
            /* ancho fijo por tarjeta */
            max-width: 320px;
            scroll-snap-align: start;
        }
    </style>
</head>

<body>
    <header>
        <h1>Demo visual — Cola (FIFO) y Pila (LIFO) con Carrusel + Lista Ligada por Mensaje</h1>
        <div class="sub">
            Última acción: <span class="pill"><?= h((string)$_SESSION['lastAction']) ?></span>
        </div>
    </header>

    <main>
        <!-- Panel de control -->
        <section class="card">
            <div class="sectionTitle">
                <h2>Controles</h2>
                <span class="muted">Agrega mensajes y mira cómo se ordenan</span>
            </div>

            <form method="post" class="grid">
                <input type="hidden" name="action" value="add" />

                <div>
                    <label>Estrellas (1 a 5)</label>
                    <select name="stars">
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?= $i ?>"><?= $i ?> ⭐</option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div>
                    <label>¿Recomienda?</label>
                    <select name="recommends">
                        <option value="yes">Sí</option>
                        <option value="no">No</option>
                    </select>
                </div>

                <div>
                    <label>Comentario</label>
                    <textarea name="text" placeholder="Ej: Todo bien / Queja: me cobraron mal / El chofer fue grosero"></textarea>
                </div>

                <div>
                    <label>Imagen (opcional)</label>
                    <input name="imageUrl" placeholder="URL o deja vacío (se genera placeholder)" />
                </div>

                <div class="btns">
                    <button type="submit">Agregar (Clasificar + Encolar/Push)</button>
                </div>
            </form>

            <hr style="border:0;border-top:1px solid rgba(255,255,255,.10); margin:14px 0;">

            <form method="post" class="btns">
      <button name="action" value="front" type="submit">Front COLA (ver primero)</button>
                <button name="action" value="dequeue" type="submit">Dequeue COLA (atender normal)</button>
      <button name="action" value="peek" type="submit">Peek PILA (ver tope)</button>
                <button name="action" value="pop" type="submit">Pop PILA (atender crítico)</button>
                <button name="action" value="reset" type="submit">Reset</button>
            </form>

            <p class="muted" style="margin-top:10px;">
                Regla demo: crítico si ⭐<=2 o “no recomienda” o keywords como “queja”, “grosero”, “cobro mal”.
                    </p>
        </section>

        <!-- Visualización -->
        <section class="grid">
            <!-- COLA -->
            <div class="card">
                <div class="sectionTitle">
                    <div>
                        <h2>COLA (FIFO) — Mensajes normales</h2>
                        <div class="muted">Front = primero en el carrusel</div>
                    </div>
                    <div class="controls">
                        <button class="navBtn" type="button" onclick="scrollCarousel('q', -1)">◀</button>
                        <button class="navBtn" type="button" onclick="scrollCarousel('q', 1)">▶</button>
                    </div>
                </div>

                <div class="carouselWrap">
                    <div id="carousel-q" class="carousel">
                        <?php if (count($normalItems) === 0): ?>
                            <div class="pill">No hay mensajes normales en cola.</div>
                        <?php endif; ?>

                        <?php foreach ($normalItems as $idx => $m):
                            /** @var Message $m */
                            $isFront = ($idx === 0);
                            $isPicked = (!empty($_SESSION['highlightId']) && $_SESSION['highlightId'] === $m->id);
                            $hl = ($isFront || $isPicked) ? 'highlightTop' : '';
                        ?>
                            <article class="item <?= $hl ?>">
                                <div class="itemTop">
                                    <div class="row">
                                        <span class="tag normal">NORMAL</span>
                                        <span class="pill">Front <?= $isFront ? '✓' : '' ?></span>
                                    </div>
                                    <span class="pill">#<?= h($m->id) ?></span>
                                </div>
                                <img class="img" src="<?= h($m->imageUrl) ?>" alt="img" />
                                <div class="itemBody">
                                    <p class="comment"><?= h($m->text) ?></p>
                                    <div class="meta">
                                        <span class="pill"><?= $m->stars ?>⭐</span>
                                        <span class="pill"><?= $m->recommends ? "Recomienda" : "No recomienda" ?></span>
                                    </div>

                                    <div class="history">
                                        <div class="historyTitle">Historial (Lista Ligada del mensaje)</div>
                                        <ul>
                                            <?php foreach ($m->history->toArray() as $ev): ?>
                                                <li><?= h((string)$ev) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- PILA -->
            <div class="card">
                <div class="sectionTitle">
                    <div>
                        <h2>PILA (LIFO) — Quejas críticas</h2>
                        <div class="muted">Top = primero en el carrusel</div>
                    </div>
                    <div class="controls">
                        <button class="navBtn" type="button" onclick="scrollCarousel('s', -1)">◀</button>
                        <button class="navBtn" type="button" onclick="scrollCarousel('s', 1)">▶</button>
                    </div>
                </div>

                <div class="carouselWrap">
                    <div id="carousel-s" class="carousel">
                        <?php if (count($criticalItems) === 0): ?>
                            <div class="pill">No hay mensajes críticos en pila.</div>
                        <?php endif; ?>

                        <?php foreach ($criticalItems as $idx => $m):
                            /** @var Message $m */
                            $isTop = ($idx === 0);
                            $isPicked = (!empty($_SESSION['highlightId']) && $_SESSION['highlightId'] === $m->id);
                            $hl = ($isTop || $isPicked) ? 'highlightTop' : '';
                        ?>
                            <article class="item <?= $hl ?>">
                                <div class="itemTop">
                                    <div class="row">
                                        <span class="tag critical">CRÍTICO</span>
                                        <span class="pill">Top <?= $isTop ? '✓' : '' ?></span>
                                    </div>
                                    <span class="pill">#<?= h($m->id) ?></span>
                                </div>
                                <img class="img" src="<?= h($m->imageUrl) ?>" alt="img" />
                                <div class="itemBody">
                                    <p class="comment"><?= h($m->text) ?></p>
                                    <div class="meta">
                                        <span class="pill"><?= $m->stars ?>⭐</span>
                                        <span class="pill"><?= $m->recommends ? "Recomienda" : "No recomienda" ?></span>
                                    </div>

                                    <div class="history">
                                        <div class="historyTitle">Historial (Lista Ligada del mensaje)</div>
                                        <ul>
                                            <?php foreach ($m->history->toArray() as $ev): ?>
                                                <li><?= h((string)$ev) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

        </section>
    </main>

    <script>
        /**
         * Navegación tipo "lista circular" para el carrusel:
         * - Si estás en el último y das ▶ => vuelve al primero
         * - Si estás en el primero y das ◀ => salta al último
         */
        function getCarousel(which) {
            return document.getElementById(which === 'q' ? 'carousel-q' : 'carousel-s');
        }

        function scrollCarousel(which, dir) {
            const el = getCarousel(which);
            if (!el) return;

            const items = el.querySelectorAll('.item');
            if (!items.length) return;

            // ancho real de un slide (incluye gap)
            const gap = 12;
            const step = items[0].getBoundingClientRect().width + gap;

            const maxIndex = items.length - 1;
            const currentIndex = Math.round(el.scrollLeft / step);
            let nextIndex = currentIndex + dir;

            // comportamiento circular
            if (nextIndex < 0) nextIndex = maxIndex;
            if (nextIndex > maxIndex) nextIndex = 0;

            el.scrollTo({ left: nextIndex * step, behavior: 'smooth' });
        }

        // Exponer para debug en consola
        window.scrollCarousel = scrollCarousel;
    </script>
</body>

</html>