<script>
(() => {
    const form = document.getElementById('bank-upload');
    const file = form.elements.file;
    const layout = form.elements.layout;
    const token = form.elements.preview;
    const summary = document.getElementById('bank-summary');
    const sample = document.getElementById('bank-sample');
    const preview = document.getElementById('bank-preview');
    const save = document.getElementById('bank-save');
    const columns = Array.from(form.querySelectorAll('[data-column]'));
    const aliases = {
        date: ['date', 'transactiondate', 'txndate', 'valuedate', 'creditdate'],
        amount: ['amount', 'transactionamount', 'amountinr', 'creditamount', 'credit'],
        reference: ['reference', 'ref', 'referenceno', 'utr', 'utrno', 'transactionid', 'upiref'],
        payer_name: ['payer', 'payername', 'sender', 'sendername', 'remitter', 'remittername'],
        direction: ['direction', 'type', 'creditdebit', 'debitcredit', 'transactiontype', 'crdr', 'drcr']
    };
    const splitAliases = {
        amount: ['credit', 'creditamount', 'creditamt', 'deposit', 'depositamount', 'depositamt', 'cr'],
        direction: ['debit', 'debitamount', 'debitamt', 'withdrawal', 'withdrawalamount', 'withdrawalamt', 'dr']
    };
    function suggest(select) {
        const key = select.dataset.column;
        const matches = layout.value === 'split' && splitAliases[key] ? splitAliases[key] : aliases[key];
        const choices = Array.from(select.options).filter(option =>
            matches.includes(option.value.toLowerCase().replace(/[^a-z]/g,'')));
        select.value = choices.length === 1 ? choices[0].value : '';
    }
    let revision = 0;
    const invalidate = () => {
        revision++;
        token.value = '';
        save.disabled = true;
        summary.textContent = '';
        sample.replaceChildren();
    };
    function split(row, delimiter) {
        const fields = [''];
        let quoted = false;
        for (let i = 0; i < row.length; ++i) {
            const char = row[i];
            if (char === '"' && quoted && row[i + 1] === '"') {
                fields[fields.length - 1] += '"';
                ++i;
            } else if (char === '"') {
                quoted = !quoted;
            } else if (!quoted && char === delimiter) {
                fields.push('');
            } else {
                fields[fields.length - 1] += char;
            }
        }
        return fields.map(value => value.trim());
    }
    form.addEventListener('change', async event => {
        invalidate();
        if (event.target === layout) {
            const split = layout.value === 'split';
            form.querySelector('[data-label="amount"]').textContent = split ? 'Credit amount (INR)' : 'Amount (INR)';
            form.querySelector('[data-label="direction"]').textContent = split ? 'Debit amount (INR)' : 'Credit / debit';
            columns.filter(select => splitAliases[select.dataset.column]).forEach(suggest);
            return;
        }
        if (event.target !== file) return;
        const selected = file.files[0];
        columns.forEach(select => select.replaceChildren(new Option('Select a column', '')));
        if (!selected) return;
        if (selected.size > 4194304) {
            summary.textContent = 'Choose a statement of 4 MB or less.';
            return;
        }
        try {
            const header = (await selected.slice(0, 32768).text()).split(/\r?\n/, 1)[0];
            if (selected !== file.files[0]) return;
            const names = [',','\t',';'].map(delimiter => split(header, delimiter)).sort((a,b) => b.length - a.length)[0];
            if (names.length < 5 || names.length > 100) {
                summary.textContent = 'Use a header row with between 5 and 100 columns.';
                return;
            }
            for (const select of columns) {
                for (const name of names) {
                    select.add(new Option(name, name));
                }
                suggest(select);
            }
        } catch {
            summary.textContent = 'Cannot read the header. Choose a UTF-8 CSV.';
        }
    });
    preview.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        invalidate();
        const current = revision;
        preview.disabled = true;
        summary.textContent = 'Checking every row…';
        try {
            const response = await fetch('/app/bank/preview', {
                method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}
            });
            const result = await response.json();
            if (current !== revision) return;
            if (!response.ok || !result.token) {
                summary.textContent = Object.values(result.errors || {}).flat()[0] || 'Could not preview this file. Refresh and retry.';
                return;
            }
            const table = document.createElement('table');
            const row = table.createTHead().insertRow();
            for (const title of ['CSV row','Date','INR','Reference','Sender']) {
                const th = document.createElement('th');
                th.textContent = title;
                row.append(th);
            }
            const body = table.createTBody();
            for (const entry of result.sample) {
                const tr = body.insertRow();
                for (const key of ['row','date','amount','reference','payer_name']) {
                    tr.insertCell().textContent = entry[key] ?? 'Missing';
                }
            }
            sample.replaceChildren(table);
            const mapped = form.elements.namedItem('map[amount]').value;
            summary.textContent = result.credits + ' credits from “' + mapped + '”, ' + result.debits + ' debits excluded. Check the sample before importing.';
            token.value = result.token;
            save.disabled = false;
        } catch {
            if (current === revision) summary.textContent = 'Preview failed. Refresh and retry.';
        } finally {
            preview.disabled = false;
        }
    });
    form.addEventListener('submit', event => {
        if (!token.value) event.preventDefault();
        save.disabled = true;
    });
})();
</script>
