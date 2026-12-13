/* =====================================================================
   Pesquisa nas combo boxes e nas listas (CEBM)

   1) <select data-pesquisa> vira uma combo box com lupa no canto.
      Clicando na lupa (ou digitando com a combo focada) o campo passa a
      aceitar texto e as opções são filtradas por QUALQUER parte da palavra,
      sem diferenciar maiúsculas/minúsculas nem acentos.

   2) <input data-pesquisa-tabela="#tabela" data-coluna="0"> recebe uma lupa
      DENTRO do próprio campo; clicando nela, o campo passa a filtrar a
      coluna indicada da tabela (nenhum campo extra é criado).
   ===================================================================== */
(function () {
    "use strict";

    const LUPA = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' +
        '<circle cx="10" cy="10" r="6.2" fill="none" stroke="currentColor" stroke-width="2.6"/>' +
        '<path d="M14.8 14.8 21 21" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"/></svg>';
    const SETA = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">' +
        '<path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    /** minúsculas e sem acentos: "Matemática" casa com "matemat" */
    function normalizar(t) {
        return String(t).normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
    }
    function somenteDigitos(t) { return String(t).replace(/\D/g, ""); }

    /** Todas as palavras digitadas precisam aparecer (em qualquer posição) */
    function combina(textoNorm, textoDigitos, consulta) {
        const tokens = normalizar(consulta).split(/\s+/).filter(Boolean);
        return tokens.every(tk => {
            if (textoNorm.includes(tk)) return true;
            const dig = somenteDigitos(tk);
            // "069.694" deve achar o CPF 06969412520
            return /\d/.test(tk) && dig.length > 0 && textoDigitos.includes(dig);
        });
    }

    /* Garante os estilos mesmo se a página não tiver o <link> do pesquisa.css */
    if (!getComputedStyle(document.documentElement).getPropertyValue("--pesquisa-css").trim()) {
        const proprio = document.querySelector('script[src*="pesquisa.js"]');
        const base = proprio ? proprio.src.replace(/pesquisa\.js.*$/, "") : "";
        const link = document.createElement("link");
        link.rel = "stylesheet";
        link.href = base + "pesquisa.css";
        document.head.appendChild(link);
    }

    let contador = 0;

    /* ----------------------------------------------------------------- *
     *  1. Combo box pesquisável
     * ----------------------------------------------------------------- */
    function criarCombo(select) {
        const uid = "combo" + (++contador);
        const wrap = document.createElement("div");
        wrap.className = "combo";
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);

        const idOriginal = select.id;
        select.classList.add("combo-nativo");
        // esconde o select original mesmo que o CSS ainda não tenha carregado
        select.style.cssText = "position:absolute;left:50%;bottom:0;width:1px;height:1px;min-height:0;padding:0;border:0;opacity:0;pointer-events:none";
        select.tabIndex = -1;
        select.setAttribute("aria-hidden", "true");
        select.removeAttribute("id");

        const campo = document.createElement("input");
        campo.type = "text";
        campo.className = "combo-campo";
        campo.readOnly = true;
        campo.autocomplete = "off";
        campo.setAttribute("role", "combobox");
        campo.setAttribute("aria-autocomplete", "list");
        campo.setAttribute("aria-expanded", "false");
        campo.setAttribute("aria-controls", uid + "-lista");
        if (idOriginal) campo.id = idOriginal;

        const lupa = document.createElement("button");
        lupa.type = "button";
        lupa.className = "combo-lupa";
        lupa.tabIndex = -1;
        lupa.setAttribute("aria-label", "Pesquisar nesta lista");
        lupa.setAttribute("aria-pressed", "false");
        lupa.title = "Pesquisar";
        lupa.innerHTML = LUPA;

        const seta = document.createElement("span");
        seta.className = "combo-seta";
        seta.innerHTML = SETA;

        const painel = document.createElement("div");
        painel.className = "combo-painel";
        painel.hidden = true;

        const lista = document.createElement("ul");
        lista.className = "combo-lista";
        lista.id = uid + "-lista";
        lista.setAttribute("role", "listbox");

        const rodape = document.createElement("div");
        rodape.className = "combo-contagem";
        rodape.setAttribute("aria-live", "polite");

        painel.append(lista, rodape);
        wrap.append(campo, lupa, seta, painel);

        const opcoes = Array.from(select.options).map((o, i) => {
            const texto = o.textContent.replace(/\s+/g, " ").trim();
            return {
                valor: o.value, texto, indice: i, desabilitada: o.disabled,
                norm: normalizar(texto), dig: somenteDigitos(texto), vazia: o.value === ""
            };
        });

        let aberto = false, pesquisando = false, visiveis = [], ativo = -1;

        const rotuloAtual = () => {
            const o = select.options[select.selectedIndex];
            return o ? o.textContent.replace(/\s+/g, " ").trim() : "";
        };

        function atualizarCampo() {
            campo.value = rotuloAtual();
            wrap.classList.toggle("combo-vazio", select.value === "");
        }

        function renderizar() {
            const consulta = pesquisando ? campo.value.trim() : "";
            visiveis = opcoes.filter(o => consulta
                ? !o.vazia && combina(o.norm, o.dig, consulta)
                : true);

            lista.textContent = "";
            visiveis.forEach((o, n) => {
                const li = document.createElement("li");
                li.id = uid + "-op" + n;
                li.setAttribute("role", "option");
                li.className = "combo-opcao" + (o.vazia ? " combo-placeholder" : "");
                li.textContent = o.texto;
                li.dataset.n = n;
                if (o.desabilitada) li.setAttribute("aria-disabled", "true");
                if (select.selectedIndex === o.indice) {
                    li.classList.add("selecionada");
                    li.setAttribute("aria-selected", "true");
                }
                lista.appendChild(li);
            });

            if (!visiveis.length) {
                const vazio = document.createElement("li");
                vazio.className = "combo-sem-resultado";
                vazio.setAttribute("role", "presentation");
                vazio.textContent = "Nenhum resultado para \u201c" + consulta + "\u201d";
                lista.appendChild(vazio);
            }

            const total = opcoes.filter(o => !o.vazia).length;
            rodape.textContent = consulta
                ? visiveis.length + " de " + total + (total === 1 ? " item" : " itens")
                : "";
            rodape.hidden = !consulta;

            // item destacado: o selecionado (lista completa) ou o primeiro resultado (busca)
            const sel = visiveis.findIndex(o => select.selectedIndex === o.indice);
            definirAtivo(consulta ? (visiveis.length ? 0 : -1) : sel);
        }

        function definirAtivo(n) {
            ativo = n;
            lista.querySelectorAll(".combo-opcao").forEach(li => li.classList.toggle("ativa", Number(li.dataset.n) === n));
            if (n >= 0) {
                const li = lista.querySelector('[data-n="' + n + '"]');
                campo.setAttribute("aria-activedescendant", li.id);
                li.scrollIntoView({ block: "nearest" });
            } else {
                campo.removeAttribute("aria-activedescendant");
            }
        }

        function abrir(modoPesquisa) {
            aberto = true;
            wrap.classList.add("aberta");
            painel.hidden = false;
            campo.setAttribute("aria-expanded", "true");
            if (modoPesquisa) entrarPesquisa("");
            else renderizar();
        }

        function entrarPesquisa(texto) {
            pesquisando = true;
            wrap.classList.add("pesquisando");
            lupa.setAttribute("aria-pressed", "true");
            campo.readOnly = false;
            campo.placeholder = rotuloAtual() || "Digite para pesquisar";
            campo.value = texto;
            campo.focus();
            renderizar();
        }

        function fechar() {
            aberto = false;
            pesquisando = false;
            wrap.classList.remove("aberta", "pesquisando");
            painel.hidden = true;
            lupa.setAttribute("aria-pressed", "false");
            campo.readOnly = true;
            campo.placeholder = "";
            campo.setAttribute("aria-expanded", "false");
            campo.removeAttribute("aria-activedescendant");
            atualizarCampo();
        }

        function escolher(o) {
            if (!o || o.desabilitada) return;
            const mudou = select.selectedIndex !== o.indice;
            select.selectedIndex = o.indice;
            fechar();
            if (mudou) select.dispatchEvent(new Event("change", { bubbles: true }));
        }

        /* --- eventos --- */
        campo.addEventListener("click", () => {
            if (!aberto) abrir(false);
            else if (!pesquisando) fechar();
        });

        lupa.addEventListener("mousedown", ev => ev.preventDefault());
        lupa.addEventListener("click", () => {
            if (aberto && pesquisando) { fechar(); campo.focus(); }
            else { if (!aberto) abrir(true); else entrarPesquisa(""); }
        });

        campo.addEventListener("input", () => { if (pesquisando) renderizar(); });

        campo.addEventListener("keydown", ev => {
            const k = ev.key;

            if (k === "ArrowDown" || k === "ArrowUp") {
                ev.preventDefault();
                if (!aberto) { abrir(false); return; }
                if (!visiveis.length) return;
                definirAtivo(k === "ArrowDown" ? Math.min(ativo + 1, visiveis.length - 1) : Math.max(ativo - 1, 0));
            } else if (k === "Home" && aberto && !pesquisando) {
                ev.preventDefault(); definirAtivo(0);
            } else if (k === "End" && aberto && !pesquisando) {
                ev.preventDefault(); definirAtivo(visiveis.length - 1);
            } else if (k === "Enter") {
                if (aberto) { ev.preventDefault(); if (ativo >= 0) escolher(visiveis[ativo]); }
                else { ev.preventDefault(); abrir(false); }
            } else if (k === " " && !pesquisando) {
                ev.preventDefault();
                if (!aberto) abrir(false);
                else if (ativo >= 0) escolher(visiveis[ativo]);
            } else if (k === "Escape") {
                if (aberto) { ev.preventDefault(); fechar(); }
            } else if (k === "Tab") {
                if (aberto) fechar();
            } else if (k.length === 1 && !ev.ctrlKey && !ev.metaKey && !ev.altKey && !pesquisando) {
                // digitar com a combo focada já começa a pesquisa
                ev.preventDefault();
                if (!aberto) abrir(false);
                entrarPesquisa(k);
            }
        });

        lista.addEventListener("mousedown", ev => ev.preventDefault());
        lista.addEventListener("click", ev => {
            const li = ev.target.closest(".combo-opcao");
            if (li) escolher(visiveis[Number(li.dataset.n)]);
        });
        lista.addEventListener("mousemove", ev => {
            const li = ev.target.closest(".combo-opcao");
            if (li && Number(li.dataset.n) !== ativo) {
                ativo = Number(li.dataset.n);
                lista.querySelectorAll(".combo-opcao").forEach(x => x.classList.toggle("ativa", x === li));
            }
        });

        document.addEventListener("pointerdown", ev => { if (aberto && !wrap.contains(ev.target)) fechar(); });
        campo.addEventListener("blur", () => {
            setTimeout(() => { if (aberto && !wrap.contains(document.activeElement)) fechar(); }, 0);
        });

        // validação nativa (campo obrigatório vazio): leva o foco ao campo visível
        select.addEventListener("invalid", () => { campo.focus(); wrap.classList.add("combo-invalida"); });
        select.addEventListener("change", () => wrap.classList.remove("combo-invalida"));

        // o rótulo original aponta para o novo campo (id transferido)
        atualizarCampo();
    }

    document.querySelectorAll("select[data-pesquisa]").forEach(criarCombo);

    /* ----------------------------------------------------------------- *
     *  2. Lupa dentro dos campos de texto existentes
     *     <input data-pesquisa-tabela="#tabela" data-coluna="0">
     *     Clicando na lupa, o PRÓPRIO campo passa a filtrar a coluna da tabela.
     * ----------------------------------------------------------------- */
    const tabelas = new Map(); // seletor -> estado da tabela

    function estadoTabela(seletor) {
        if (tabelas.has(seletor)) return tabelas.get(seletor);
        const tabela = document.querySelector(seletor);
        if (!tabela) return null;

        const linhas = Array.from(tabela.querySelectorAll("tr")).filter(tr => tr.querySelector("td"));
        const vazio = document.createElement("tr");
        vazio.className = "linha-sem-resultado";
        vazio.hidden = true;
        vazio.innerHTML = '<td colspan="' + tabela.querySelector("tr").children.length + '"></td>';
        tabela.appendChild(vazio);

        const estado = { linhas, vazio, filtros: new Map() };
        estado.aplicar = function () {
            let achou = 0;
            linhas.forEach(tr => {
                let mostra = true;
                estado.filtros.forEach((consulta, coluna) => {
                    if (!consulta.trim() || !mostra) return;
                    const texto = tr.cells[coluna] ? tr.cells[coluna].textContent : "";
                    mostra = combina(normalizar(texto), somenteDigitos(texto), consulta);
                });
                tr.hidden = !mostra;
                if (mostra) achou++;
            });
            const ativos = Array.from(estado.filtros.values()).filter(q => q.trim());
            vazio.hidden = achou !== 0 || !ativos.length;
            vazio.firstChild.textContent = "Nenhum resultado para \u201c" + ativos.join(" + ") + "\u201d.";
        };
        tabelas.set(seletor, estado);
        return estado;
    }

    document.querySelectorAll("input[data-pesquisa-tabela]").forEach(input => {
        if (input.readOnly) return; // campo travado (edição de registro): não recebe lupa

        const estado = estadoTabela(input.dataset.pesquisaTabela);
        if (!estado) return;
        const coluna = parseInt(input.dataset.coluna || "0", 10);

        const wrap = document.createElement("div");
        wrap.className = "campo-lupa";
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        const botao = document.createElement("button");
        botao.type = "button";
        botao.className = "lupa-btn";
        botao.setAttribute("aria-pressed", "false");
        botao.setAttribute("aria-label", "Pesquisar na lista");
        botao.title = "Pesquisar na lista";
        botao.innerHTML = LUPA;
        wrap.appendChild(botao);

        const placeholderOriginal = input.placeholder;
        const restricoes = ["pattern", "maxlength"].map(nome => [nome, input.getAttribute(nome)]);
        const nomeCampo = (placeholderOriginal || "texto").toLowerCase();
        let pesquisando = false;

        function entrar() {
            pesquisando = true;
            wrap.classList.add("pesquisando");
            botao.setAttribute("aria-pressed", "true");
            input.dataset.valorOriginal = input.value;
            input.value = "";
            input.placeholder = "Pesquisar " + nomeCampo + " na lista";
            input.required = false;
            restricoes.forEach(([nome]) => input.removeAttribute(nome));
            input.focus();
        }

        function sair() {
            pesquisando = false;
            wrap.classList.remove("pesquisando");
            botao.setAttribute("aria-pressed", "false");
            input.value = input.dataset.valorOriginal || "";
            input.placeholder = placeholderOriginal;
            input.required = input.dataset.obrigatorio === "1";
            restricoes.forEach(([nome, valor]) => {
                if (valor !== null) input.setAttribute(nome, valor);
            });
            estado.filtros.delete(coluna);
            estado.aplicar();
        }

        input.dataset.obrigatorio = input.required ? "1" : "0";

        botao.addEventListener("mousedown", ev => ev.preventDefault());
        botao.addEventListener("click", () => { pesquisando ? sair() : entrar(); if (!pesquisando) input.focus(); });

        input.addEventListener("input", () => {
            if (!pesquisando) return;
            estado.filtros.set(coluna, input.value);
            estado.aplicar();
        });

        input.addEventListener("keydown", ev => {
            if (!pesquisando) return;
            if (ev.key === "Escape") { sair(); }
            // Enter durante a pesquisa não pode enviar o cadastro
            if (ev.key === "Enter") ev.preventDefault();
        });

        // proteção: se o formulário for enviado com um campo em modo pesquisa, sai do modo e não envia
        if (input.form) {
            input.form.addEventListener("submit", ev => {
                if (pesquisando) { ev.preventDefault(); sair(); }
            });
        }
    });

    /* ----------------------------------------------------------------- *
     *  3. Área de envio de arquivo (Importar)
     * ----------------------------------------------------------------- */
    document.querySelectorAll(".dropzone").forEach(zona => {
        const input = zona.querySelector("input[type=file]");
        const nome = zona.querySelector(".dz-nome");
        const tamanho = zona.querySelector(".dz-tamanho");
        const titulo = zona.querySelector(".dz-titulo");
        const tituloOriginal = titulo.innerHTML;
        const aviso = zona.parentNode.querySelector(".dz-aviso");
        const extensoes = (input.accept || "").split(",").map(s => s.trim().toLowerCase()).filter(s => s.startsWith("."));

        function formatar(bytes) {
            return bytes < 1024 ? bytes + " B" : bytes < 1048576 ? (bytes / 1024).toFixed(1).replace(".", ",") + " KB"
                : (bytes / 1048576).toFixed(1).replace(".", ",") + " MB";
        }

        function atualizar() {
            const arq = input.files[0];
            if (arq && extensoes.length && !extensoes.some(e => arq.name.toLowerCase().endsWith(e))) {
                input.value = "";
                zona.classList.remove("com-arquivo");
                titulo.innerHTML = tituloOriginal;
                if (aviso) { aviso.hidden = false; aviso.textContent = "Selecione um arquivo " + extensoes.join(" ou ") + "."; }
                return;
            }
            if (aviso) aviso.hidden = true;
            zona.classList.toggle("com-arquivo", !!arq);
            titulo.innerHTML = arq ? "Arquivo selecionado. <u>Clique para trocar</u>" : tituloOriginal;
            if (arq) { nome.textContent = arq.name; tamanho.textContent = formatar(arq.size); }
        }

        input.addEventListener("change", atualizar);
        ["dragenter", "dragover"].forEach(e => zona.addEventListener(e, () => zona.classList.add("arrastando")));
        ["dragleave", "drop"].forEach(e => zona.addEventListener(e, () => zona.classList.remove("arrastando")));
    });
})();
