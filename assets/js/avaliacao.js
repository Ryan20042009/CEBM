(() => {
    "use strict";

    const diario = document.getElementById("iddiario");
    if (diario && typeof diario.form.requestSubmit === "function") {
        const formulario = diario.form;
        diario.addEventListener("change", () => {
            if (diario.value) formulario.requestSubmit();
        });
        formulario.classList.add("diario-abertura-automatica");
        document.getElementById("abrir-diario").hidden = true;
    }

    const painel = document.getElementById("painel-avaliacao");
    if (!painel) return;

    const tabela = document.getElementById("tabela-rolagem");
    const linhas = [...painel.querySelectorAll("[data-aluno]")];
    const busca = document.getElementById("buscar-aluno");
    const filtro = document.getElementById("situacao-nota");
    const feedback = document.getElementById("estado-salvamento");
    const botaoSalvar = document.getElementById("salvar-pendencias");
    const limiteFlexiveis = 5;
    const mediaMinima = Number(painel.dataset.mediaMinima);
    const estados = new Map();
    let fila = Promise.resolve();
    let houveSalvamento = false;

    const normalizar = texto => texto.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
    const formatar = valor => valor.toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const numero = valor => Number.parseFloat(valor.replace(",", "."));

    function filtrar() {
        const termos = normalizar(busca.value).split(/\s+/).filter(Boolean);
        let visiveis = 0;
        for (const linha of linhas) {
            const identificacao = normalizar(linha.querySelector(".avaliacao-aluno").textContent);
            const corresponde = termos.every(termo => identificacao.includes(termo))
                && (!filtro.value || filtro.value === linha.dataset.situacao);
            // Mantém a linha visível enquanto o professor ainda está editando nela.
            linha.hidden = !corresponde && !linha.contains(document.activeElement);
            visiveis += Number(!linha.hidden);
        }
        document.getElementById("total-visiveis").textContent = visiveis + " de " + linhas.length + " alunos";
        document.getElementById("avaliacao-vazia").hidden = visiveis !== 0;
        tabela.hidden = visiveis === 0;
    }

    function notasDaLinha(linha, salvo) {
        let simulado = null;
        let recuperacao = null;
        let flexiveis = 0;
        let temNota = false;
        for (const campo of linha.querySelectorAll('input[type="number"]')) {
            const valor = salvo ? estados.get(campo)?.salvo ?? campo.value : campo.value;
            if (valor === "") continue;
            const nota = numero(valor);
            if (Number.isNaN(nota)) continue;
            temNota = true;
            if (campo.dataset.campo === "simulado") simulado = nota;
            if (campo.dataset.campo === "recuperacao") recuperacao = nota;
            if (campo.dataset.campo.startsWith("flexivel")) flexiveis += nota;
        }
        return temNota ? Math.round(((recuperacao ?? simulado ?? 0) + flexiveis) * 100) / 100 : null;
    }

    function atualizarResumo(linha) {
        const media = notasDaLinha(linha, true);
        linha.dataset.situacao = media === null ? "sem-nota" : (media < mediaMinima ? "abaixo" : "na-media");
        const semNota = linhas.filter(item => item.dataset.situacao === "sem-nota").length;
        document.getElementById("total-com-nota").textContent = linhas.length - semNota;
        document.getElementById("total-sem-nota").textContent = semNota;
        document.getElementById("total-abaixo").textContent = linhas.filter(item => item.dataset.situacao === "abaixo").length;
        filtrar();
    }

    function atualizarMedia(linha) {
        const nota = notasDaLinha(linha, false);
        linha.querySelector(".media").textContent = nota === null ? "—" : formatar(nota);
    }

    function maximoDoCampo(input) {
        if (!input.dataset.campo.startsWith("flexivel")) return 5;

        let soma = 0;
        for (const campo of input.closest("tr").querySelectorAll('input[data-campo^="flexivel"]')) {
            if (campo !== input) soma += numero(campo.value) || 0;
        }
        return Math.max(0, Math.round((limiteFlexiveis - soma) * 100) / 100);
    }

    function validar(input) {
        if (input.type !== "number") {
            return input.value.length <= input.maxLength
                ? "" : "A observação pode ter até " + input.maxLength + " caracteres.";
        }
        if (input.validity.badInput) return "Digite uma nota válida.";
        if (!input.value) return "";
        if (!/^(?:[0-9]+(?:\.[0-9]{0,2})?|\.[0-9]{1,2})$/.test(input.value)) {
            return "Digite uma nota de 0 a 5 com até duas casas decimais.";
        }
        const maximo = maximoDoCampo(input);
        return numero(input.value) <= maximo + 1e-9
            ? "" : "O máximo para este campo é " + formatar(maximo) + ".";
    }

    function atualizarLimites(linha) {
        for (const campo of linha.querySelectorAll('input[type="number"]')) {
            campo.max = maximoDoCampo(campo);
        }
    }

    let aviso, temporizador;
    function avisar(input, texto) {
        if (!aviso) {
            aviso = document.createElement("div");
            aviso.className = "nota-aviso";
            aviso.setAttribute("role", "alert");
            document.body.appendChild(aviso);
        }
        aviso.textContent = texto;
        aviso.hidden = false;
        const retangulo = input.getBoundingClientRect();
        aviso.style.top = Math.max(8, Math.min(retangulo.bottom + 6, window.innerHeight - aviso.offsetHeight - 8)) + "px";
        aviso.style.left = Math.max(8, Math.min(retangulo.left, window.innerWidth - aviso.offsetWidth - 8)) + "px";
        clearTimeout(temporizador);
        temporizador = setTimeout(() => { aviso.hidden = true; }, 3500);
    }

    function temPendencia(input, estado) {
        return input.value !== estado.salvo || estado.emFila || estado.incerto || !!estado.erro || input.validity.badInput;
    }

    function mostrarEstado() {
        if (!feedback) return;
        let trabalhando = 0;
        let pendentes = 0;
        let falha = "";
        for (const [input, estado] of estados) {
            const pendente = temPendencia(input, estado);
            pendentes += Number(pendente);
            trabalhando += Number(estado.emFila);
            if (estado.erro) falha = estado.erro;
            input.dataset.salvamento = estado.erro ? "erro" : (pendente ? "pendente" : "");
        }
        feedback.dataset.erro = falha ? "sim" : "nao";
        feedback.textContent = falha ? "Ainda há alterações sem confirmação. " + falha
            : (trabalhando ? "Salvando alterações…" : (pendentes ? "Alterações pendentes."
                : (houveSalvamento ? "Alterações salvas." : "As alterações são salvas ao sair do campo.")));
        botaoSalvar.hidden = !pendentes || !!trabalhando;
    }

    async function gravar(input, valor) {
        const dados = new FormData();
        dados.append("iddiario", painel.dataset.diario);
        dados.append("matricula", input.dataset.matricula);
        dados.append("campo", input.dataset.campo);
        dados.append("valor", valor);

        const controle = new AbortController();
        const tempo = setTimeout(() => controle.abort(), 12000);
        try {
            const resposta = await fetch("avaliacao.php", { method: "POST", body: dados, signal: controle.signal });
            const resultado = await resposta.json();
            if (!resposta.ok || !resultado.sucesso) {
                const falha = new Error(resultado.mensagem || "O sistema não conseguiu confirmar o salvamento.");
                falha.respostaRecebida = resposta.status < 500;
                throw falha;
            }
        } finally {
            clearTimeout(tempo);
        }
    }

    function agendar(input) {
        const estado = estados.get(input);
        const erro = validar(input);
        if (erro) {
            estado.erro = erro;
            avisar(input, erro);
            mostrarEstado();
            return;
        }
        if (!temPendencia(input, estado)) return;

        estado.proximo = input.value;
        estado.erro = "";
        if (estado.emFila) return;

        estado.emFila = true;
        mostrarEstado();
        fila = fila.then(async () => {
            try {
                while (estado.proximo !== null) {
                    const valor = estado.proximo;
                    estado.proximo = null;
                    if (estado.salvo === valor && !estado.incerto) continue;

                    try {
                        await gravar(input, valor);
                        estado.salvo = valor;
                        estado.erro = "";
                        estado.incerto = false;
                        houveSalvamento = true;
                        atualizarResumo(input.closest("tr"));
                    } catch (falha) {
                        if (!falha.respostaRecebida) estado.incerto = true;
                        estado.erro = falha instanceof TypeError || falha instanceof SyntaxError || falha.name === "AbortError"
                            ? "Confira a conexão e tente salvar novamente." : falha.message;
                    }
                }
            } finally {
                estado.emFila = false;
                mostrarEstado();
            }
        });
    }

    for (const campo of painel.querySelectorAll(".campo-nota:not([readonly])")) {
        estados.set(campo, { salvo: campo.value, valido: campo.value, proximo: null, emFila: false, incerto: false, erro: "" });
        campo.addEventListener("input", () => {
            const estado = estados.get(campo);
            estado.erro = "";
            if (!campo.validity.badInput) {
                const erro = validar(campo);
                if (erro) {
                    campo.value = estado.valido;
                    avisar(campo, erro);
                } else {
                    estado.valido = campo.value;
                }
            }
            const linha = campo.closest("tr");
            atualizarLimites(linha);
            atualizarMedia(linha);
            mostrarEstado();
        });
        campo.addEventListener("blur", () => agendar(campo));
        if (campo.type === "number") {
            campo.addEventListener("wheel", evento => {
                if (document.activeElement === campo) evento.preventDefault();
            }, { passive: false });
        }
    }
    for (const linha of linhas) atualizarLimites(linha);

    if (botaoSalvar) {
        botaoSalvar.addEventListener("click", () => {
            for (const [campo, estado] of estados) {
                if (temPendencia(campo, estado)) agendar(campo);
            }
        });
        window.addEventListener("beforeunload", evento => {
            if ([...estados].some(([campo, estado]) => temPendencia(campo, estado))) {
                evento.preventDefault();
                evento.returnValue = "";
            }
        });
    }

    painel.addEventListener("keydown", evento => {
        const atual = evento.target;
        if (!estados.has(atual) || evento.ctrlKey || evento.metaKey || evento.altKey) return;

        if (atual.type === "number" && ["e", "E", "+", "-"].includes(evento.key)) {
            evento.preventDefault();
            return;
        }
        const horizontal = evento.key === "ArrowLeft" || evento.key === "ArrowRight";
        if (!horizontal && !["Enter", "ArrowDown", "ArrowUp"].includes(evento.key)) return;
        if (horizontal && evento.shiftKey) return;

        const linha = atual.closest("tr");
        const campos = [...linha.querySelectorAll(".campo-nota")];
        const indice = campos.indexOf(atual);
        let destino;
        if (horizontal) {
            const esquerda = evento.key === "ArrowLeft";
            if (atual.type === "text") {
                const borda = esquerda ? 0 : atual.value.length;
                if (atual.selectionStart !== borda || atual.selectionEnd !== borda) return;
            }
            destino = campos[indice + (esquerda ? -1 : 1)];
            if (!destino) return;
        } else {
            const visiveis = linhas.filter(item => !item.hidden);
            const passo = evento.key === "ArrowUp" || (evento.key === "Enter" && evento.shiftKey) ? -1 : 1;
            destino = visiveis[visiveis.indexOf(linha) + passo]?.querySelectorAll(".campo-nota")[indice];
        }
        evento.preventDefault();
        if (destino) {
            destino.focus({ preventScroll: true });
            destino.select();
            destino.scrollIntoView?.({ block: "nearest", inline: "nearest" });
        } else if (evento.key === "Enter") {
            agendar(atual);
        }
    });

    busca.addEventListener("input", filtrar);
    filtro.addEventListener("change", filtrar);
    tabela.addEventListener("focusout", () => setTimeout(filtrar, 0));
    document.getElementById("avaliacao-filtros").hidden = false;
    filtrar();
})();
