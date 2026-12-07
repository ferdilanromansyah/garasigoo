/**
 * GarasiGo Credit Simulation Calculator (Precision Velocity Edition)
 * Formulas:
 * - Flat: bunga_total = plafon * (r / 100) * (n / 12); cicilan = (plafon + bunga_total) / n
 * - Anuitas: i = r / 1200; cicilan = plafon * i * (1+i)^n / ((1+i)^n - 1); if r=0: plafon / n
 * - Sliding: pokok_tetap = plafon / n; bunga(t) = saldo_awal(t) * i; cicilan(t) = pokok_tetap + bunga(t); total_bunga = i * plafon * (n+1) / 2
 */

(function(global) {
    'use strict';

    function calculateCreditJS(price, dp, tenor, annualRate, scheme) {
        price = parseFloat(price) || 0;
        dp = parseFloat(dp) || 0;
        tenor = parseInt(tenor) || 0;
        annualRate = parseFloat(annualRate) || 0;

        let normScheme = (scheme || 'flat').toLowerCase();
        if (normScheme === 'anuitas' || normScheme === 'efektif') {
            normScheme = 'anuitas';
        } else if (normScheme === 'sliding' || normScheme === 'menurun' || normScheme === 'efektif_menurun') {
            normScheme = 'sliding';
        } else {
            normScheme = 'flat';
        }

        if (price <= 0 || tenor <= 0 || dp < 0 || dp >= price || annualRate < 0) {
            return {
                valid: false,
                scheme: normScheme,
                principal: 0,
                monthly_installment: 0,
                first_installment: 0,
                last_installment: 0,
                total_interest: 0,
                total_payment: 0,
                interest_percentage: 0,
                principal_percentage: 0
            };
        }

        const principal = price - dp;
        const i = (annualRate / 100) / 12; // r / 1200 unrounded

        let monthlyInstallment = 0;
        let firstInstallment = 0;
        let lastInstallment = 0;
        let totalInterest = 0;
        let totalPayment = 0;

        if (normScheme === 'anuitas') {
            if (annualRate === 0) {
                monthlyInstallment = principal / tenor;
                totalPayment = principal;
                totalInterest = 0;
            } else {
                const factor = Math.pow(1 + i, tenor);
                monthlyInstallment = (principal * i * factor) / (factor - 1);
                totalPayment = monthlyInstallment * tenor;
                totalInterest = totalPayment - principal;
            }
            firstInstallment = monthlyInstallment;
            lastInstallment = monthlyInstallment;
        } else if (normScheme === 'sliding') {
            const fixedPrincipal = principal / tenor;
            let currentBalance = principal;
            for (let t = 1; t <= tenor; t++) {
                const interest_t = annualRate > 0 ? (currentBalance * i) : 0;
                const cicilan_t = fixedPrincipal + interest_t;
                if (t === 1) firstInstallment = cicilan_t;
                if (t === tenor) lastInstallment = cicilan_t;
                totalInterest += interest_t;
                currentBalance -= fixedPrincipal;
            }
            totalPayment = principal + totalInterest;
            monthlyInstallment = firstInstallment;
        } else {
            // Flat scheme
            totalInterest = principal * (annualRate / 100) * (tenor / 12);
            totalPayment = principal + totalInterest;
            monthlyInstallment = totalPayment / tenor;
            firstInstallment = monthlyInstallment;
            lastInstallment = monthlyInstallment;
        }

        const interestPct = totalPayment > 0 ? ((totalInterest / totalPayment) * 100) : 0;
        const principalPct = totalPayment > 0 ? ((principal / totalPayment) * 100) : 0;

        return {
            valid: true,
            scheme: normScheme,
            principal: Math.round(principal * 100) / 100,
            monthly_installment: Math.round(monthlyInstallment * 100) / 100,
            first_installment: Math.round(firstInstallment * 100) / 100,
            last_installment: Math.round(lastInstallment * 100) / 100,
            total_interest: Math.round(totalInterest * 100) / 100,
            total_payment: Math.round(totalPayment * 100) / 100,
            interest_percentage: Math.round(interestPct * 100) / 100,
            principal_percentage: Math.round(principalPct * 100) / 100
        };
    }

    function generateAmortizationScheduleJS(price, dp, tenor, annualRate, scheme) {
        let normScheme = (scheme || 'anuitas').toLowerCase();
        if (normScheme === 'sliding' || normScheme === 'menurun') {
            normScheme = 'sliding';
        } else if (normScheme === 'flat') {
            normScheme = 'flat';
        } else {
            normScheme = 'anuitas';
        }

        const calc = calculateCreditJS(price, dp, tenor, annualRate, normScheme);
        if (!calc.valid) return [];

        const principal = calc.principal;
        const i = (annualRate / 100) / 12;
        const schedule = [];

        if (normScheme === 'sliding') {
            const fixedPrincipal = principal / tenor;
            let currentBalance = principal;

            for (let month = 1; month <= tenor; month++) {
                const beginningBalance = currentBalance;
                const interestPortion = annualRate > 0 ? (beginningBalance * i) : 0;
                const principalPortion = fixedPrincipal;
                const installment = principalPortion + interestPortion;
                let endingBalance = (month === tenor) ? 0 : Math.max(0, beginningBalance - principalPortion);

                const rowInterestPct = installment > 0 ? Math.round((interestPortion / installment) * 1000) / 10 : 0;

                schedule.push({
                    month: month,
                    beginning_balance: Math.round(beginningBalance * 100) / 100,
                    interest_portion: Math.round(interestPortion * 100) / 100,
                    principal_portion: Math.round(principalPortion * 100) / 100,
                    monthly_installment: Math.round(installment * 100) / 100,
                    ending_balance: Math.round(endingBalance * 100) / 100,
                    interest_percentage: rowInterestPct
                });

                currentBalance = endingBalance;
            }
        } else if (normScheme === 'flat') {
            const fixedPrincipal = principal / tenor;
            const fixedInterest = calc.total_interest / tenor;
            const installment = fixedPrincipal + fixedInterest;
            let currentBalance = principal;

            for (let month = 1; month <= tenor; month++) {
                const beginningBalance = currentBalance;
                const interestPortion = fixedInterest;
                let principalPortion = fixedPrincipal;
                let endingBalance = (month === tenor) ? 0 : Math.max(0, beginningBalance - principalPortion);

                if (month === tenor) {
                    principalPortion = beginningBalance;
                }

                const rowInterestPct = installment > 0 ? Math.round((interestPortion / installment) * 1000) / 10 : 0;

                schedule.push({
                    month: month,
                    beginning_balance: Math.round(beginningBalance * 100) / 100,
                    interest_portion: Math.round(interestPortion * 100) / 100,
                    principal_portion: Math.round(principalPortion * 100) / 100,
                    monthly_installment: Math.round(installment * 100) / 100,
                    ending_balance: Math.round(endingBalance * 100) / 100,
                    interest_percentage: rowInterestPct
                });

                currentBalance = endingBalance;
            }
        } else {
            // Anuitas
            const monthlyInstallment = calc.monthly_installment;
            let currentBalance = principal;

            for (let month = 1; month <= tenor; month++) {
                const beginningBalance = currentBalance;
                const interestPortion = annualRate > 0 ? (beginningBalance * i) : 0;
                let principalPortion = monthlyInstallment - interestPortion;
                let installment = monthlyInstallment;
                let endingBalance = 0;

                if (month === tenor || principalPortion > beginningBalance) {
                    principalPortion = beginningBalance;
                    installment = principalPortion + interestPortion;
                    endingBalance = 0;
                } else {
                    endingBalance = Math.max(0, beginningBalance - principalPortion);
                }

                const rowInterestPct = installment > 0 ? Math.round((interestPortion / installment) * 1000) / 10 : 0;

                schedule.push({
                    month: month,
                    beginning_balance: Math.round(beginningBalance * 100) / 100,
                    interest_portion: Math.round(interestPortion * 100) / 100,
                    principal_portion: Math.round(principalPortion * 100) / 100,
                    monthly_installment: Math.round(installment * 100) / 100,
                    ending_balance: Math.round(endingBalance * 100) / 100,
                    interest_percentage: rowInterestPct
                });

                currentBalance = endingBalance;
            }
        }

        return schedule;
    }

    function formatRupiahJS(number) {
        return 'Rp ' + (Math.round(number) || 0).toLocaleString('id-ID');
    }

    global.calculateCreditJS = calculateCreditJS;
    global.generateAmortizationScheduleJS = generateAmortizationScheduleJS;
    global.formatRupiahJS = formatRupiahJS;

})(typeof window !== 'undefined' ? window : (typeof globalThis !== 'undefined' ? globalThis : this));
