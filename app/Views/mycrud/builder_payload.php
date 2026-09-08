<script>
// Register independently of optional UI libraries (e.g. Sortable).
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('builderForm');
    if (!form) return;
        function fieldInputTokens(name) {
            const tokens = [];

            name.replace(/([^[\]]+)|\[([^\]]*)\]/g, function (_, plain, bracket) {
                tokens.push(plain !== undefined ? plain : bracket);
                return '';
            });

            return tokens;
        }

        function setNestedFieldValue(root, tokens, value) {
            let current = root;

            tokens.forEach(function (token, index) {
                const last = index === tokens.length - 1;
                const next = tokens[index + 1];

                if (token === '') {
                    if (!Array.isArray(current)) {
                        return;
                    }

                    if (last) {
                        current.push(value);
                        return;
                    }

                    const child = next === '' ? [] : Object.create(null);
                    current.push(child);
                    current = child;
                    return;
                }

                if (last) {
                    if (Object.prototype.hasOwnProperty.call(current, token)) {
                        if (!Array.isArray(current[token])) {
                            current[token] = [current[token]];
                        }

                        current[token].push(value);
                    } else {
                        current[token] = value;
                    }

                    return;
                }

                if (
                    !Object.prototype.hasOwnProperty.call(current, token)
                    || current[token] === null
                    || typeof current[token] !== 'object'
                ) {
                    current[token] = next === '' ? [] : Object.create(null);
                }

                current = current[token];
            });
        }


    form.addEventListener('formdata', event => {
        const data = event.formData;
        const payload = Object.create(null);
        for (const [name, value] of data.entries()) {
            if (name === 'builderConfigJson') continue;
            setNestedFieldValue(payload, fieldInputTokens(name), String(value));
        }
        // Preserve native POST/CSRF handling while removing the variable-count limit.
        const csrfName = form.dataset.csrfName;
        for (const name of [...new Set(data.keys())]) {
            if (name !== csrfName) data.delete(name);
        }
        data.set('builderPayloadVersion', '1');
        data.set('builderConfigJson', JSON.stringify(payload));
    });
});
</script>
