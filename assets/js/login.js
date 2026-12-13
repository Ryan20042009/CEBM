/* Login CEBM - alternância Funcionário/Aluno */
(function () {
    "use strict";

    const abas = {
        funcionario: document.getElementById("aba-funcionario"),
        aluno: document.getElementById("aba-aluno")
    };
    const forms = {
        funcionario: document.getElementById("form-funcionario"),
        aluno: document.getElementById("form-aluno")
    };
    const grupo = document.querySelector(".login-abas");
    const paineis = document.getElementById("paineis");

    /* Altura do contêiner acompanha o formulário visível (com transição) */
    function ajustarAltura() {
        const ativo = paineis.querySelector(".painel.ativo");
        paineis.style.height = ativo.offsetHeight + 8 + "px"; // +8 = respiro do padding
    }

    paineis.classList.add("sem-transicao");
    ajustarAltura();
    requestAnimationFrame(() => requestAnimationFrame(() => paineis.classList.remove("sem-transicao")));
    window.addEventListener("resize", () => {
        paineis.classList.add("sem-transicao");
        ajustarAltura();
        requestAnimationFrame(() => paineis.classList.remove("sem-transicao"));
    });

    function mostrar(qual, focar) {
        if (forms[qual].classList.contains("ativo")) return;

        for (const nome of Object.keys(abas)) {
            const ativa = nome === qual;
            abas[nome].classList.toggle("ativa", ativa);
            abas[nome].setAttribute("aria-selected", ativa ? "true" : "false");
            abas[nome].tabIndex = ativa ? 0 : -1;
            forms[nome].classList.toggle("ativo", ativa);
        }
        grupo.dataset.ativa = qual;
        ajustarAltura();

        if (focar) {
            setTimeout(() => forms[qual].querySelector("input[type=text]").focus({ preventScroll: true }), 120);
        }
    }

    abas.funcionario.addEventListener("click", () => mostrar("funcionario", true));
    abas.aluno.addEventListener("click", () => mostrar("aluno", true));

    // Setas esquerda/direita alternam entre as abas
    grupo.addEventListener("keydown", ev => {
        if (ev.key !== "ArrowLeft" && ev.key !== "ArrowRight") return;
        ev.preventDefault();
        const proximo = ev.key === "ArrowRight" ? "aluno" : "funcionario";
        mostrar(proximo, false);
        abas[proximo].focus();
    });

    /* Foco inicial (na senha quando o erro foi de credenciais) */
    const ativo = paineis.querySelector(".painel.ativo");
    const comErro = ativo.querySelector(".erro");
    const alvo = comErro && ativo.querySelector("input[type=password]")
        ? ativo.querySelector("input[type=password]")
        : ativo.querySelector("input[type=text]");
    if (alvo) alvo.focus({ preventScroll: true });
})();
