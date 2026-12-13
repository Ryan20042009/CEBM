/* Máscaras dos campos de cadastro e login. */
document.addEventListener("input", (evento) => {
    const campo = evento.target;
    if (!(campo instanceof HTMLInputElement) || campo.closest(".campo-lupa.pesquisando")) return;

    if (campo.hasAttribute("data-limite-senha")) {
        const limite = Number(campo.dataset.limiteSenha);
        const bytes = new TextEncoder().encode(campo.value).length;
        campo.setCustomValidity(bytes > limite || campo.value.includes("\0")
            ? "Use uma senha válida de até " + limite + " bytes."
            : "");
        return;
    }

    const mascara = campo.dataset.mascara;
    if (mascara !== "cpf" && mascara !== "digitos") return;

    const cursor = campo.selectionStart ?? campo.value.length;
    const digitosAntes = campo.value.slice(0, cursor).replace(/\D/g, "").length;
    const digitos = campo.value.replace(/\D/g, "").slice(0, mascara === "cpf" ? 11 : campo.maxLength);
    const formatado = mascara === "cpf"
        ? digitos.replace(/^(\d{3})(\d)/, "$1.$2")
            .replace(/^(\d{3})\.(\d{3})(\d)/, "$1.$2.$3")
            .replace(/\.(\d{3})(\d)/, ".$1-$2")
        : digitos;
    if (campo.value === formatado) return;

    campo.value = formatado;
    let posicao = 0;
    let contagem = 0;
    while (posicao < formatado.length && contagem < digitosAntes) {
        if (/\d/.test(formatado[posicao])) contagem++;
        posicao++;
    }
    campo.setSelectionRange(posicao, posicao);
}, true);
