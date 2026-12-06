import { clsx, type ClassValue } from "clsx";
import { twMerge } from "tailwind-merge";

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

/**
 * Safe parser for dates, handling ISO 8601 strings and Indonesian/European DD-MM-YYYY format
 */
export function safeParseDate(dateStr: any): Date {
  if (!dateStr) return new Date();
  if (dateStr instanceof Date) return dateStr;
  
  const str = String(dateStr).trim();
  
  // Match DD-MM-YYYY HH:mm:ss or DD-MM-YYYY HH:mm
  const dmyMatch = str.match(/^(\d{2})-(\d{2})-(\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?/);
  if (dmyMatch) {
    const [_, day, month, year, hour = "00", minute = "00", second = "00"] = dmyMatch;
    return new Date(Number(year), Number(month) - 1, Number(day), Number(hour), Number(minute), Number(second));
  }
  
  return new Date(str);
}


/**
 * Resolves an image URL to bypass Nginx static file 404s on VPS environments
 * without a proper public/storage symlink.
 */
export function resolveImageUrl(url: string | null | undefined): string | null {
  if (!url) return null;
  
  // If it's static public assets starting with assets/
  if (url.startsWith('assets/') || url.startsWith('/assets/')) {
    return url.startsWith('/') ? url : `/${url}`;
  }
  
  // If the URL contains /storage/, extract everything after it to use the file-asset fallback
  const storageMatch = url.match(/\/storage\/(.*)$/);
  if (storageMatch && storageMatch[1]) {
    return `/file-asset?p=${encodeURIComponent(storageMatch[1])}`;
  }
  
  // If the URL starts with storage/ directly (from DB raw value)
  if (url.startsWith('storage/')) {
    return `/file-asset?p=${encodeURIComponent(url.replace('storage/', ''))}`;
  }
  
  // If it's a full external HTTP URL that doesn't contain /storage/
  if (url.startsWith('http://') || url.startsWith('https://')) {
    return url;
  }
  
  // If it's just a raw path without storage/ (e.g., 'proofs/xxx.png' or 'images/information/xxx.jpg')
  // We assume it belongs in storage
  let cleanUrl = url.startsWith('/') ? url.substring(1) : url;
  return `/file-asset?p=${encodeURIComponent(cleanUrl)}`;
}

/**
 * Determines whether a transaction actually deducts the student's saldo (balance).
 * Business rule:
 * - IN / topup -> false (adds saldo, green "+Rp")
 * - Non-saldo bill payments (Transfer, Tunai, Xendit, VA) -> false (royal purple "Rp", no "-")
 * - Saldo deductions (POS / Kantin / Bill paid via Saldo/Balance) -> true (red "-Rp")
 */
export function isSaldoDeductionTransaction(tx: {
  type?: string;
  category?: string;
  merchant?: string;
  method?: string;
  payment_method_type?: string;
}): boolean {
  const txType = String(tx.type ?? "").toUpperCase();
  if (txType === "IN") return false;

  const pmType = String(tx.payment_method_type ?? "").toUpperCase();
  if (pmType === "BALANCE") return true;

  const cat = String(tx.category ?? "").toUpperCase();
  if (cat === "BILL" || cat === "SPP") {
    const methodText = `${tx.merchant ?? ""} ${tx.method ?? ""}`.toUpperCase();
    return methodText.includes("SALDO") || methodText.includes("BALANCE");
  }

  // POS / Kantin / other balance outflows deduct saldo
  return true;
}

/**
 * Returns semantic Tailwind classes for a prominent payment method pill badge.
 */
export function getPaymentMethodBadgeClass(method?: string | null): string {
  const m = String(method ?? "").toUpperCase();
  if (m.includes("TRANSFER") || m.includes("BANK") || m.includes("VA")) {
    return "bg-blue-50 text-blue-700 border-blue-200";
  }
  if (m.includes("TUNAI") || m.includes("CASH")) {
    return "bg-teal-50 text-teal-700 border-teal-200";
  }
  if (m.includes("SALDO") || m.includes("BALANCE")) {
    return "bg-rose-50 text-rose-700 border-rose-200";
  }
  return "bg-purple-50 text-purple-700 border-purple-200";
}
