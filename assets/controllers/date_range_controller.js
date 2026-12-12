import { Controller } from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["customInputs", "dateFrom", "dateTo"]

    connect() {
        const select = this.element.querySelector("select")
        if (select && select.value === "custom") {
            this._showCustom()
        }
    }

    updateRange(event) {
        const range = event.target.value

        if (range === "custom") {
            this._showCustom()
            return
        }

        this._hideCustom()
        this._navigate(range)
    }

    updateCustom() {
        const from = this.hasDateFromTarget ? this.dateFromTarget.value : ""
        const to = this.hasDateToTarget ? this.dateToTarget.value : ""

        if (from !== "" && to !== "") {
            this._navigate("custom", from, to)
        }
    }

    _navigate(range, from = null, to = null) {
        const url = new URL(window.location.href)
        url.searchParams.set("range", range)

        if (from !== null && to !== null) {
            url.searchParams.set("date_from", from)
            url.searchParams.set("date_to", to)
        } else {
            url.searchParams.delete("date_from")
            url.searchParams.delete("date_to")
        }

        window.location.assign(url.toString())
    }

    _showCustom() {
        if (this.hasCustomInputsTarget) {
            this.customInputsTarget.classList.remove("hidden")
        }
    }

    _hideCustom() {
        if (this.hasCustomInputsTarget) {
            this.customInputsTarget.classList.add("hidden")
        }
    }
}
