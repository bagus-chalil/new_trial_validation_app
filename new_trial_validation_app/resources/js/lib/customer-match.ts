import type { CustomerOption } from '@/components/validation/customer-brand-fields';

/** Same rule as CustomerBrandController::normalizeCode(): "kki ces" -> "KKI-CES". */
export function normalizeCustomerCode(code: string): string {
    return code
        .trim()
        .toUpperCase()
        .replace(/[\s_-]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

/** Company name without legal form, punctuation and case, so "PT. Maju" and "pt maju" are equal. */
function coreName(name: string): string {
    return name
        .toLowerCase()
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .replace(/\b(pt|cv|tbk|ltd|inc|co)\b/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export interface CustomerMatches {
    /** Already registered under this very name (legal form and punctuation aside). */
    same?: CustomerOption;
    /** Registered names that look like what is being typed. */
    similar: CustomerOption[];
}

export function matchCustomers(
    name: string,
    customers: CustomerOption[],
): CustomerMatches {
    const typed = coreName(name);

    if (typed.length < 3) {
        return { similar: [] };
    }

    const words = typed.split(' ').filter((w) => w.length >= 3);
    const scored = customers
        .map((customer) => {
            const core = coreName(customer.name);

            if (core === typed) {
                return { customer, score: 100 };
            }

            if (core.includes(typed) || (core && typed.includes(core))) {
                return { customer, score: 50 };
            }

            const theirs = core.split(' ');
            const hits = words.filter((w) =>
                theirs.some((x) => x.startsWith(w) || w === x),
            ).length;

            // Half of the words is a hint worth showing; one common word like "indonesia" is not.
            return {
                customer,
                score:
                    words.length > 0 && hits >= 2 && hits / words.length >= 0.5
                        ? hits
                        : 0,
            };
        })
        .filter((x) => x.score > 0)
        .sort((a, b) => b.score - a.score);

    const same = scored.find((x) => x.score === 100)?.customer;

    return {
        same,
        similar: same ? [] : scored.slice(0, 3).map((x) => x.customer),
    };
}
