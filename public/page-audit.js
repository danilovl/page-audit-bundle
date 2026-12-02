(function () {
    'use strict'

    const TONES = ['run', 'ok', 'warn', 'bad', 'muted']

    function setText(root, name, value) {
        document.querySelectorAll(`[data-page-audit-field="${name}"]`).forEach(element => {
            element.textContent = value
        })
    }

    function render(root, data) {
        setText(root, 'statusLabel', data.statusLabel)
        setText(root, 'phaseLabel', data.phaseLabel)
        setText(root, 'progressText', data.progressText)
        setText(root, 'progress', data.progress + '%')
        setText(root, 'processedText', data.processedText)
        setText(root, 'durationText', data.durationText)

        document.querySelectorAll('[data-page-audit-dot]').forEach(element => {
            TONES.forEach(tone => element.classList.remove('pa-dot--' + tone))
            element.classList.add('pa-dot--' + data.statusTone)
        })

        document.querySelectorAll('[data-page-audit-queued-hint]').forEach(element => {
            element.classList.toggle('pa-hidden', data.status !== 'queued')
        })

        document.querySelectorAll('[data-page-audit-resume]').forEach(element => {
            element.classList.toggle('pa-hidden', !data.canResume)
        })

        root.querySelectorAll('[data-page-audit-meter]').forEach(element => {
            element.style.width = data.progress + '%'
        })
    }

    async function request(url, token) {
        const options = {
            headers: {Accept: 'application/json'},
            credentials: 'same-origin'
        }

        if (token !== null) {
            options.method = 'POST'
            options.headers['X-CSRF-Token'] = token
        }

        const response = await fetch(url, options)

        return response.ok ? response.json() : null
    }

    function watch(root) {
        const statusUrl = root.dataset.pageAuditStatus
        const tickUrl = root.dataset.pageAuditTick || ''
        const token = root.dataset.pageAuditToken || ''
        const interval = Number(root.dataset.pageAuditRefresh) || 3000
        const isTickMode = tickUrl !== ''

        const next = async () => {
            let data = null

            try {
                data = isTickMode ? await request(tickUrl, token) : await request(statusUrl, null)
            } catch (error) {
                data = null
            }

            if (data === null) {
                setTimeout(next, interval * 2)

                return
            }

            render(root, data)

            if (!data.isActive) {
                window.location.reload()

                return
            }

            setTimeout(next, isTickMode ? 250 : interval)
        }

        setTimeout(next, isTickMode ? 100 : interval)
    }

    function bindStartForm(form) {
        const submit = form.querySelector('[data-page-audit-submit]')
        const status = form.querySelector('[data-page-audit-database-status]')
        const overwrite = form.querySelector('[data-page-audit-overwrite]')
        const target = form.querySelector('[data-page-audit-target]')
        const okText = form.dataset.pageAuditOk || ''

        const selectedOption = select => select ? select.options[select.selectedIndex] || null : null

        const update = () => {
            const checked = form.querySelector('input[name="database_mode"]:checked')
            const mode = checked ? checked.value : 'copy'

            form.querySelectorAll('[data-page-audit-mode]').forEach(panel => {
                panel.classList.toggle('pa-hidden', panel.dataset.pageAuditMode !== mode)
            })

            const panel = form.querySelector(`[data-page-audit-mode="${mode}"]`)
            const option = selectedOption(panel ? panel.querySelector('select') : null)
            const error = option === null ? (form.dataset.pageAuditEmpty || '') : (option.dataset.error || '')
            const isCopy = mode === 'copy'

            if (status) {
                status.textContent = error === '' ? okText : error
                status.classList.toggle('is-error', error !== '')
            }

            if (target) {
                target.textContent = isCopy && option ? option.dataset.target || '' : ''
            }

            if (overwrite) {
                const overwriteText = isCopy && option ? option.dataset.overwrite || '' : ''
                overwrite.textContent = overwriteText
                overwrite.classList.toggle('pa-hidden', overwriteText === '')
            }

            if (submit && !submit.hasAttribute('data-page-audit-locked')) {
                submit.disabled = error !== ''
            }
        }

        const updateIsolation = () => {
            const checked = form.querySelector('input[name="isolation_mode"]:checked')
            const isManual = checked !== null && checked.value === 'manual'

            const isolationCard = document.querySelector('[data-page-audit-isolation-card]')
            if (isolationCard) {
                isolationCard.open = isManual
            }

            document.querySelectorAll('[data-page-audit-isolation]').forEach(element => {
                const isVisible = (element.dataset.pageAuditIsolation === 'manual') === isManual
                element.classList.toggle('pa-hidden', !isVisible)
                if (element.tagName === 'SELECT') {
                    element.disabled = !isManual
                }
            })

            form.querySelectorAll('[data-page-audit-isolation-hint]').forEach(hint => {
                hint.classList.toggle('pa-hidden', (hint.dataset.pageAuditIsolationHint === 'manual') !== isManual)
            })

            document.querySelectorAll('[data-page-audit-isolation-extra]').forEach(extra => {
                const [key, mode] = extra.dataset.pageAuditIsolationExtra.split(':')
                const select = document.querySelector(`[data-page-audit-isolation-key="${key}"]`)
                const isModeMatched = mode === '*' || (select !== null && select.value === mode)
                const isVisible = isManual && isModeMatched
                extra.classList.toggle('pa-hidden', !isVisible)
                extra.querySelectorAll('input, select').forEach(field => {
                    field.disabled = !isVisible
                })
            })
        }

        form.querySelectorAll('select, input[type="radio"]').forEach(element => {
            element.addEventListener('change', update)
            element.addEventListener('change', updateIsolation)
        })

        document.querySelectorAll('[data-page-audit-isolation-key]').forEach(element => {
            element.addEventListener('change', updateIsolation)
        })

        updateIsolation()

        update()
    }

    function bindRunList(section) {
        const token = section.dataset.pageAuditToken || ''
        const counter = section.querySelector('[data-page-audit-run-count]')
        const selectAll = section.querySelector('[data-page-audit-select-all]')
        const deleteSelected = section.querySelector('[data-page-audit-delete-selected]')
        const selectedCount = section.querySelector('[data-page-audit-selected-count]')
        const checkboxes = () => Array.from(section.querySelectorAll('[data-page-audit-select]'))
        const selectedIds = () => checkboxes().filter(box => box.checked).map(box => box.value)

        const updateSelection = () => {
            const ids = selectedIds()
            const boxes = checkboxes()
            if (selectedCount) {
                selectedCount.textContent = String(ids.length)
            }
            if (deleteSelected) {
                deleteSelected.disabled = ids.length === 0
            }
            if (selectAll) {
                selectAll.checked = boxes.length > 0 && ids.length === boxes.length
                selectAll.indeterminate = ids.length > 0 && ids.length < boxes.length
            }
        }

        const removeRows = ids => {
            ids.forEach(id => {
                const row = section.querySelector(`[data-page-audit-run="${id}"]`)
                if (row) {
                    row.remove()
                }
            })

            const rows = section.querySelectorAll('[data-page-audit-run]')
            if (counter) {
                counter.textContent = String(rows.length)
            }
            if (rows.length === 0) {
                const table = section.querySelector('.pa-table-wrap')
                if (table) {
                    const empty = document.createElement('div')
                    empty.className = 'pa-empty'
                    empty.textContent = section.dataset.pageAuditEmptyText || ''
                    table.replaceWith(empty)
                }
            }

            updateSelection()
        }

        const send = async (url, body) => {
            const response = await fetch(url, {
                method: 'POST',
                body,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
            if (!response.ok) {
                throw new Error(String(response.status))
            }
            const data = await response.json()
            const storage = document.querySelector('[data-page-audit-storage]')
            if (storage && typeof data.storage === 'string') {
                storage.innerHTML = data.storage
                storage.querySelectorAll('form[data-page-audit-confirm]').forEach(bindConfirm)
            }

            return Array.isArray(data.deleted) ? data.deleted : []
        }

        section.querySelectorAll('[data-page-audit-delete-form]').forEach(form => {
            form.addEventListener('submit', async event => {
                event.preventDefault()
                const message = form.dataset.pageAuditConfirm || ''
                if (message !== '' && !window.confirm(message)) {
                    return
                }
                try {
                    const deleted = await send(form.action, new FormData(form))
                    removeRows(deleted)
                } catch (error) {
                    form.submit()
                }
            })
        })

        if (deleteSelected) {
            deleteSelected.addEventListener('click', async () => {
                const ids = selectedIds()
                const message = deleteSelected.dataset.pageAuditConfirm || ''
                if (ids.length === 0 || (message !== '' && !window.confirm(message))) {
                    return
                }
                const body = new FormData()
                body.append('_token', token)
                ids.forEach(id => body.append('ids[]', id))
                deleteSelected.disabled = true
                try {
                    const deleted = await send(deleteSelected.dataset.pageAuditDeleteSelected, body)
                    removeRows(deleted)
                } catch (error) {
                    updateSelection()
                }
            })
        }

        if (selectAll) {
            selectAll.addEventListener('change', () => {
                checkboxes().forEach(box => {
                    box.checked = selectAll.checked
                })
                updateSelection()
            })
        }

        section.addEventListener('change', event => {
            if (event.target instanceof HTMLInputElement && event.target.hasAttribute('data-page-audit-select')) {
                updateSelection()
            }
        })

        updateSelection()
    }

    function bindClamp(element) {
        if (element.scrollHeight <= element.clientHeight + 4) {
            element.classList.add('pa-clamp--open')

            return
        }

        const button = document.createElement('button')
        button.type = 'button'
        button.className = 'pa-clamp__toggle'
        button.textContent = element.dataset.pageAuditMore || '…'
        button.addEventListener('click', () => {
            element.classList.add('pa-clamp--open')
            button.remove()
        })
        element.after(button)
    }

    function bindConfirm(form) {
        form.addEventListener('submit', event => {
            const message = form.dataset.pageAuditConfirm || ''
            if (message !== '' && !window.confirm(message)) {
                event.preventDefault()
            }
        })
    }

    function openAnchor() {
        const id = window.location.hash.slice(1)
        if (id === '') {
            return
        }

        const details = document.querySelector(`[data-page-audit-anchor="${CSS.escape(id)}"]`)
        if (details instanceof HTMLDetailsElement) {
            details.open = true
        }
    }

    function bindCollapse(details) {
        const storageKey = `page-audit.${details.dataset.pageAuditCollapse}`
        try {
            const state = window.localStorage.getItem(storageKey)
            if (state !== null) {
                details.open = state === 'open'
            }
        } catch (error) {
        }

        details.addEventListener('toggle', () => {
            try {
                window.localStorage.setItem(storageKey, details.open ? 'open' : 'closed')
            } catch (error) {
            }
        })
    }

    function bindPlot(plot) {
        const area = plot.querySelector('[data-page-audit-plot-area]')
        const ticks = plot.querySelector('[data-page-audit-plot-ticks]')
        const selection = plot.querySelector('[data-page-audit-plot-selection]')
        const card = plot.closest('.pa-card')
        const reset = card ? card.querySelector('[data-page-audit-plot-reset]') : null
        const initialTicks = ticks.innerHTML
        const full = {
            x: [Math.log10(Number(plot.dataset.timeMin)), Math.log10(Number(plot.dataset.timeMax))],
            y: [Math.log10(Number(plot.dataset.queryMin)), Math.log10(Number(plot.dataset.queryMax))]
        }
        let range = null
        let start = null

        const ratio = (value, minimum, bounds) => (Math.log10(Math.max(value, minimum)) - bounds[0]) / (bounds[1] - bounds[0])

        const timeLabel = value => value < 1000 ? `${Math.round(value)} ms` : `${Number((value / 1000).toFixed(1))} s`

        const tickValues = bounds => {
            const from = Math.pow(10, bounds[0])
            const to = Math.pow(10, bounds[1])
            for (const steps of [[1, 2, 5], [1, 3], [1]]) {
                const values = []
                for (let power = Math.floor(bounds[0]); power <= Math.ceil(bounds[1]); power++) {
                    steps.forEach(step => {
                        const value = step * Math.pow(10, power)
                        if (value >= from && value <= to) {
                            values.push(value)
                        }
                    })
                }
                if (values.length <= 9) {
                    return values
                }
            }

            return []
        }

        const renderTicks = () => {
            const parts = []
            tickValues(range.x).forEach(value => {
                const left = ratio(value, 0, range.x) * 100
                parts.push(`<span class="pa-plot__line pa-plot__line--v" style="left: ${left}%"></span><span class="pa-plot__tick pa-plot__tick--x" style="left: ${left}%">${timeLabel(value)}</span>`)
            })
            tickValues(range.y).forEach(value => {
                const top = 100 - ratio(value, 0, range.y) * 100
                const label = value >= 1 ? Math.round(value) : value
                parts.push(`<span class="pa-plot__line pa-plot__line--h" style="top: ${top}%"></span><span class="pa-plot__tick pa-plot__tick--y" style="top: ${top}%">${label}</span>`)
            })
            ticks.innerHTML = parts.join('')
        }

        const apply = () => {
            const current = range || full
            const minimumX = Number(plot.dataset.timeMin)
            const minimumY = Number(plot.dataset.queryMin)
            area.querySelectorAll('[data-x], [data-y]').forEach(element => {
                const hasX = element.dataset.x !== undefined
                const hasY = element.dataset.y !== undefined
                const left = hasX ? ratio(Number(element.dataset.x), minimumX, current.x) * 100 : null
                const top = hasY ? 100 - ratio(Number(element.dataset.y), minimumY, current.y) * 100 : null
                const isOutside = (left !== null && (left < 0 || left > 100)) || (top !== null && (top < 0 || top > 100))
                element.classList.toggle('pa-hidden', isOutside)
                if (left !== null) {
                    element.style.left = `${left}%`
                }
                if (top !== null) {
                    element.style.top = `${top}%`
                }
            })

            if (range === null) {
                ticks.innerHTML = initialTicks
            } else {
                renderTicks()
            }

            if (reset) {
                reset.classList.toggle('pa-hidden', range === null)
            }
        }

        const point = event => {
            const box = area.getBoundingClientRect()

            return {
                x: Math.min(Math.max(event.clientX - box.left, 0), box.width),
                y: Math.min(Math.max(event.clientY - box.top, 0), box.height),
                width: box.width,
                height: box.height
            }
        }

        area.addEventListener('mousedown', event => {
            if (event.button !== 0 || event.target.closest('a')) {
                return
            }
            event.preventDefault()
            start = point(event)
        })

        window.addEventListener('mousemove', event => {
            if (start === null) {
                return
            }
            const current = point(event)
            selection.classList.remove('pa-hidden')
            selection.style.left = `${Math.min(start.x, current.x)}px`
            selection.style.top = `${Math.min(start.y, current.y)}px`
            selection.style.width = `${Math.abs(current.x - start.x)}px`
            selection.style.height = `${Math.abs(current.y - start.y)}px`
        })

        window.addEventListener('mouseup', event => {
            if (start === null) {
                return
            }
            const end = point(event)
            selection.classList.add('pa-hidden')
            const isTooSmall = Math.abs(end.x - start.x) < 8 || Math.abs(end.y - start.y) < 8
            if (!isTooSmall) {
                const current = range || full
                const spanX = current.x[1] - current.x[0]
                const spanY = current.y[1] - current.y[0]
                const left = Math.min(start.x, end.x) / end.width
                const right = Math.max(start.x, end.x) / end.width
                const top = Math.min(start.y, end.y) / end.height
                const bottom = Math.max(start.y, end.y) / end.height
                range = {
                    x: [current.x[0] + left * spanX, current.x[0] + right * spanX],
                    y: [current.y[0] + (1 - bottom) * spanY, current.y[0] + (1 - top) * spanY]
                }
                apply()
            }
            start = null
        })

        area.addEventListener('dblclick', () => {
            range = null
            apply()
        })

        if (reset) {
            reset.addEventListener('click', () => {
                range = null
                apply()
            })
        }
    }

    function bindCopy(button) {
        button.addEventListener('click', async () => {
            const code = button.parentElement ? button.parentElement.querySelector('[data-page-audit-snippet]') : null
            if (!code) {
                return
            }

            const text = code.textContent || ''
            try {
                await navigator.clipboard.writeText(text)
            } catch (error) {
                const range = document.createRange()
                range.selectNodeContents(code)
                const selection = window.getSelection()
                if (selection) {
                    selection.removeAllRanges()
                    selection.addRange(range)
                }
                document.execCommand('copy')
            }

            const label = button.textContent
            button.textContent = button.dataset.pageAuditCopied || label
            window.setTimeout(() => {
                button.textContent = label
            }, 1500)
        })
    }

    function bindBaseUrl(input) {
        const form = input.form
        const options = form ? Array.from(form.querySelectorAll('[data-page-audit-base-url-option]')) : []
        const normalize = value => value.trim().replace(/\/+$/, '')
        const warning = form ? form.querySelector('[data-page-audit-base-url-warning]') : null
        let known = []
        try {
            known = JSON.parse(input.dataset.pageAuditBaseUrl || '[]')
        } catch (error) {
            known = []
        }
        const highlight = () => {
            const value = normalize(input.value)
            const isKnown = value === '' || known.includes(value)
            options.forEach(option => {
                option.classList.toggle('is-active', option.dataset.pageAuditBaseUrlOption === value)
            })
            if (warning) {
                warning.classList.toggle('pa-hidden', isKnown)
            }
        }

        options.forEach(option => {
            option.addEventListener('click', () => {
                input.value = option.dataset.pageAuditBaseUrlOption || ''
                highlight()
                input.focus()
            })
        })
        input.addEventListener('input', highlight)
        highlight()
    }

    function init() {
        document.querySelectorAll('[data-page-audit-status]').forEach(watch)
        document.querySelectorAll('[data-page-audit-start]').forEach(bindStartForm)
        document.querySelectorAll('[data-page-audit-runs]').forEach(bindRunList)
        document.querySelectorAll('[data-page-audit-clamp]').forEach(bindClamp)
        document.querySelectorAll('[data-page-audit-collapse]').forEach(bindCollapse)
        document.querySelectorAll('[data-page-audit-plot]').forEach(bindPlot)
        document.querySelectorAll('[data-page-audit-copy]').forEach(bindCopy)
        document.querySelectorAll('[data-page-audit-base-url]').forEach(bindBaseUrl)
        document.querySelectorAll('form[data-page-audit-confirm]:not([data-page-audit-delete-form])').forEach(bindConfirm)
        window.addEventListener('hashchange', openAnchor)
        openAnchor()
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init)
    } else {
        init()
    }
})()
