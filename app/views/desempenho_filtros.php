<?php foreach ($filtros ?? [] as $nome => $filtro): ?>
    <div class="campo-arquivo">
        <label for="<?= e($nome) ?>"><?= e($filtro["rotulo"]) ?></label>
        <select id="<?= e($nome) ?>" name="<?= e($nome) ?>">
            <option value=""><?= e($filtro["todos"]) ?></option>
            <?php foreach ($filtro["opcoes"] as $valor => $rotulo): ?>
                <option value="<?= e($valor) ?>" <?= (string) $valor === $filtro["valor"] ? "selected" : "" ?>>
                    <?= e($rotulo) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
<?php endforeach; ?>
