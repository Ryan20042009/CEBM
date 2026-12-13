const abrir = document.getElementById("abrir-boletim-pdf");
const janela = document.getElementById("janela-boletim");
const area = document.getElementById("boletim-pdf-pagina");
const anterior = document.getElementById("boletim-pagina-anterior");
const seguinte = document.getElementById("boletim-pagina-seguinte");
const estado = document.getElementById("boletim-pdf-estado");

let carregamento;
let documento;
let renderizacao;
let paginaAtual = 1;
let sessao = 0;
let quadro = 0;

function atualizarControles() {
    anterior.disabled = !documento || paginaAtual <= 1;
    seguinte.disabled = !documento || paginaAtual >= documento.numPages;
}

function mostrarFalha() {
    estado.textContent = "Não foi possível mostrar o boletim aqui. Use o link para abrir o arquivo PDF.";
    area.setAttribute("aria-busy", "false");
}

async function mostrarPagina() {
    if (!documento || !janela.open) return;
    const pedido = ++quadro;
    const numero = paginaAtual;
    renderizacao?.cancel();
    area.setAttribute("aria-busy", "true");
    estado.textContent = "Carregando página " + numero + "…";
    atualizarControles();

    try {
        const pagina = await documento.getPage(numero);
        if (pedido !== quadro || !janela.open) return;
        const original = pagina.getViewport({ scale: 1 });
        const larguraDisponivel = Math.max(1, area.clientWidth - 16);
        const escalaTela = Math.min(larguraDisponivel / original.width, 1.5);
        const escalaPixels = Math.min(window.devicePixelRatio || 1, 2);
        const viewport = pagina.getViewport({ scale: escalaTela * escalaPixels });
        const canvas = document.createElement("canvas");
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        canvas.style.width = viewport.width / escalaPixels + "px";
        canvas.setAttribute("role", "img");
        canvas.setAttribute("aria-label", "Página " + numero + " do boletim em PDF");
        renderizacao = pagina.render({ canvas, viewport });
        await renderizacao.promise;

        if (pedido !== quadro || !janela.open) return;
        area.replaceChildren(canvas);
        area.scrollTop = 0;
        estado.textContent = "Página " + numero + " de " + documento.numPages;
        area.setAttribute("aria-busy", "false");
    } catch (erro) {
        if (pedido === quadro && janela.open && erro.name !== "RenderingCancelledException") mostrarFalha();
    }
}

function encerrarPdf() {
    sessao++;
    quadro++;
    renderizacao?.cancel();
    renderizacao = null;
    documento = null;
    carregamento?.destroy().catch(() => {});
    carregamento = null;
    area.replaceChildren();
}

if (typeof janela.showModal === "function") {
    abrir.addEventListener("click", async (evento) => {
        if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        evento.preventDefault();
        encerrarPdf();
        const pedido = sessao;
        paginaAtual = 1;
        atualizarControles();
        estado.textContent = "Carregando boletim…";
        area.setAttribute("aria-busy", "true");
        janela.showModal();

        try {
            const pdfjs = await import("../pdfjs/pdf.min.js");
            if (pedido !== sessao || !janela.open) return;
            pdfjs.GlobalWorkerOptions.workerSrc = new URL("../pdfjs/pdf.worker.min.js", import.meta.url).href;
            carregamento = pdfjs.getDocument({
                url: abrir.href,
                standardFontDataUrl: new URL("../pdfjs/standard_fonts/", import.meta.url).href,
                isEvalSupported: false,
                useWasm: false,
            });
            const pdf = await carregamento.promise;
            if (pedido !== sessao || !janela.open) return;
            documento = pdf;
            await mostrarPagina();
        } catch {
            if (pedido === sessao && janela.open) mostrarFalha();
        }
    });

    anterior.addEventListener("click", () => {
        if (!documento || paginaAtual <= 1) return;
        paginaAtual--;
        mostrarPagina();
    });
    seguinte.addEventListener("click", () => {
        if (!documento || paginaAtual >= documento.numPages) return;
        paginaAtual++;
        mostrarPagina();
    });
    janela.addEventListener("close", () => {
        if (janela.open) return;
        encerrarPdf();
        abrir.focus({ preventScroll: true });
    });
    let redimensionar;
    window.addEventListener("resize", () => {
        if (!janela.open || !documento) return;
        clearTimeout(redimensionar);
        redimensionar = setTimeout(mostrarPagina, 120);
    });
}
