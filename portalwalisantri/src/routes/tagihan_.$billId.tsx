import { createFileRoute, useNavigate, useParams } from "@tanstack/react-router";
import { useEffect, useMemo, useState } from "react";
import { ArrowLeft, Check, CheckCircle2, Loader2, Building2, CreditCard, Smartphone, ShieldCheck, Download, X, Receipt } from "lucide-react";
import { toast } from "sonner";
import { useSantri } from "@/contexts/SantriContext";
import { SantriSwitcherTrigger } from "@/components/SantriSwitcher";
import { useQuery, useMutation } from "@tanstack/react-query";
import { fetchBillDetail, postCheckout, fetchPaymentMethods } from "@/lib/api";
import { Text } from "@/components/Text";

export const Route = createFileRoute("/tagihan_/$billId")({
  component: BillDetail,
  head: () => ({
    meta: [{ title: `Detail Tagihan — SantriPay` }],
  }),
});

const fmt = (n: number) =>
  new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", minimumFractionDigits: 0 }).format(n);

const toTitleCase = (str: string) => {
  if (!str) return "";
  return str.split(" ").map(w => w.charAt(0).toUpperCase() + w.slice(1).toLowerCase()).join(" ");
};

const formatThousand = (n: number | undefined | null) => {
  if (n === undefined || n === null) return "";
  if (n === 0) return "";
  return new Intl.NumberFormat("id-ID").format(n);
};

function BillDetail() {
  const { billId } = useParams({ from: "/tagihan_/$billId" });
  const navigate = useNavigate();
  const { active, isLoading: isLoadingSantri } = useSantri();
  const [picked, setPicked] = useState<Set<string>>(new Set());
  const [customAmounts, setCustomAmounts] = useState<Record<string, number>>({});
  const [showConfirmModal, setShowConfirmModal] = useState(false);
  const [highlightedRowId, setHighlightedRowId] = useState<string | null>(null);

  const { data: detailData, isLoading: isLoadingDetail, isError, refetch } = useQuery({
    queryKey: ["bill-detail", billId],
    queryFn: async () => {
      const res = await fetchBillDetail(billId);
      return res.data;
    },
  });

  const bill = useMemo(() => {
    if (!detailData) return null;
    const b = detailData.bill;
    const details = detailData.details || [];
    
    const mappedInstallments = detailData.bills.map((d: any) => ({
      id: String(d.id),
      label: d.translated_month ? `${toTitleCase(d.translated_month)} ${d.year}` : toTitleCase(d.name || ''),
      month: d.translated_month || '',
      monthNum: Number(d.month),
      year: Number(d.year),
      amount: Number(d.remaining_amount ?? d.amount),
      originalAmount: Number(d.amount),
      baseAmount: Number(d.base_amount ?? d.amount),
      extraAmount: Number(d.extra_amount ?? 0),
      isGrandfathered: !!d.is_grandfathered,
      paidTransactionsCount: Number(d.paid_transactions_count ?? 0),
      paidAmount: Number(d.paid_amount ?? 0),
      paid: d.status === "PAID",
      isPendingConfirmation: !!d.is_pending_confirmation,
      isPendingPayment: !!d.is_pending_payment,
      pendingTransactionId: d.pending_transaction_id,
    }));

    // Sort installments in academic year order: July (7) to June (6)
    mappedInstallments.sort((a: any, b: any) => {
      const aNum = Number(a.monthNum);
      const bNum = Number(b.monthNum);
      
      // Fallback if month values are invalid or non-numeric
      if (isNaN(aNum) || isNaN(bNum) || aNum < 1 || aNum > 12 || bNum < 1 || bNum > 12) {
        return a.id.localeCompare(b.id);
      }

      // Academic index: July (7) is 0, December (12) is 5, January (1) is 6, June (6) is 11
      const aIndex = aNum >= 7 ? aNum - 7 : aNum + 5;
      const bIndex = bNum >= 7 ? bNum - 7 : bNum + 5;

      if (a.year !== b.year) {
        return a.year - b.year;
      }
      return aIndex - bIndex;
    });

    return {
      id: billId,
      name: detailData.billType.name,
      shortName: detailData.billType.name,
      academicYear: detailData.academic_year_name || detailData.billType.academic_year?.name || '',
      total: detailData.summary.total,
      paid: detailData.summary.paid,
      installments: mappedInstallments,
    };
  }, [detailData]);

  const [paymentOptions, setPaymentOptions] = useState<Record<string, "LUNAS" | "ANGSUR">>({});

  useEffect(() => {
    if (bill?.installments) {
      const initialAmounts: Record<string, number> = {};
      const initialOptions: Record<string, "LUNAS" | "ANGSUR"> = {};
      bill.installments.forEach((it) => {
        if (!it.paid && !it.isPendingConfirmation && !it.isPendingPayment) {
          initialAmounts[it.id] = it.amount;
          initialOptions[it.id] = "LUNAS";
        }
      });
      setCustomAmounts(initialAmounts);
      setPaymentOptions(initialOptions);
    }
  }, [bill]);

  const pickedTotal = useMemo(
    () => bill?.installments
      .filter((i: any) => picked.has(i.id))
      .reduce((a: number, b: any) => {
        const amt = detailData?.billType?.payment_input_type === 'FREE'
          ? (customAmounts[b.id] ?? b.amount)
          : b.amount;
        return a + amt;
      }, 0) || 0,
    [picked, bill?.installments, customAmounts, detailData?.billType?.payment_input_type],
  );

  const [method, setMethod] = useState<string>("");

  const { data: methodsRes, isLoading: isLoadingMethods } = useQuery({
    queryKey: ["payment-methods", "BILL", Array.from(picked), bill?.installments?.[0]?.id],
    queryFn: async () => {
      const billIds =
        Array.from(picked).length > 0
          ? Array.from(picked)
          : bill?.installments?.[0]?.id
          ? [bill.installments[0].id]
          : [];
      const res = await fetchPaymentMethods({ type: "BILL", bill_ids: billIds });
      return res.data;
    },
    enabled: !!bill,
  });

  const methods = useMemo(() => {
    if (!methodsRes) return [];
    return methodsRes.flatMap((m: any) => {
      if (m.type === "BALANCE") {
        const isSaldoVisible = (active as any)?.show_pwa_saldo !== false;
        const allowSaldoPayment = (active as any)?.allow_pwa_saldo_payment !== false;
        if (!isSaldoVisible || !allowSaldoPayment || m.is_disabled) {
          return [];
        }
        const studentBalance = active?.saldo ?? 0;
        if (studentBalance < pickedTotal) {
          return [];
        }
        return [{
          id: m.id,
          payment_method_id: m.id,
          label: m.name,
          desc: `Bayar instan menggunakan Saldo Santri (Saldo: ${fmt(studentBalance)})`,
          icon: CreditCard,
          fee: 0,
          account: "-",
          holder: "-",
        }];
      }
      if (m.type === "TRANSFER") {
        return (m.banks || []).map((b: any) => ({
          id: b.id,
          payment_method_id: m.id,
          label: b.name,
          desc: "Transfer manual antar bank",
          icon: Building2,
          fee: 0,
          account: b.account_number,
          holder: b.account_name,
        }));
      }
      if (m.type === "XENDIT") {
        return [{
          id: m.id,
          payment_method_id: m.id,
          label: m.name,
          desc: "Pembayaran otomatis via Xendit",
          icon: CreditCard,
          fee: 0,
          account: "-",
          holder: "-",
        }];
      }
      return [];
    });
  }, [methodsRes, active?.saldo, pickedTotal]);

  const selectedMethod = useMemo(() => methods.find((m: any) => m.id === method), [method, methods]);

  useEffect(() => {
    if (methods.length > 0) {
      if (!method || !methods.some((m: any) => m.id === method)) {
        setMethod(methods[0].id);
      }
    } else {
      setMethod("");
    }
  }, [methods, method]);

  const checkoutMutation = useMutation({
    mutationFn: async ({ 
      installmentIds, 
      methodId, 
      customAmounts 
    }: { 
      installmentIds: string[], 
      methodId: string, 
      customAmounts?: Record<string, number> 
    }) => {
      const res = await postCheckout({
        bill_ids: installmentIds,
        payment_method_id: methodId,
        custom_amounts: customAmounts,
      });
      return res.data;
    },
    onSuccess: (data) => {
      navigate({ to: "/pembayaran/$payId", params: { payId: String(data.transaction.id) } });
    },
  });

  const unpaid = useMemo(() => bill?.installments.filter((i: any) => !i.paid && !i.isPendingConfirmation && !i.isPendingPayment) || [], [bill]);
  const allUnpaidPicked = unpaid.length > 0 && unpaid.every((i: any) => picked.has(i.id));

  const togglePick = (id: string) =>
    setPicked((s) => {
      const n = new Set(s);
      if (n.has(id)) {
        const idx = unpaid.findIndex((item: any) => item.id === id);
        if (idx !== -1) {
          for (let i = idx; i < unpaid.length; i++) {
            n.delete(unpaid[i].id);
          }
        }
      } else {
        n.add(id);
      }
      return n;
    });

  const togglePickAll = () =>
    setPicked(allUnpaidPicked ? new Set() : new Set(unpaid.map((i) => i.id)));

  const handleOpenCheckoutModal = (clickedInstallmentId?: string) => {
    if (clickedInstallmentId) {
      const idx = unpaid.findIndex((item: any) => item.id === clickedInstallmentId);
      const isOrderDisabled = idx !== -1 && idx > 0 && !picked.has(unpaid[idx - 1].id);

      if (isOrderDisabled) {
        const prevItem = idx > 0 ? unpaid[idx - 1] : null;
        toast.warning(`Harap pilih tagihan ${prevItem?.label || "sebelumnya"} terlebih dahulu.`);
        return;
      }

      if (!picked.has(clickedInstallmentId)) {
        setHighlightedRowId(clickedInstallmentId);
        setTimeout(() => setHighlightedRowId(null), 1600);
        toast.warning("Silakan centang tagihan terlebih dahulu sebelum melanjutkan pembayaran.");
        return;
      }
    } else {
      if (picked.size === 0) {
        if (unpaid.length > 0) {
          setHighlightedRowId(unpaid[0].id);
          setTimeout(() => setHighlightedRowId(null), 1600);
        }
        toast.warning("Silakan centang tagihan terlebih dahulu sebelum melanjutkan pembayaran.");
        return;
      }
    }

    if (!selectedMethod) {
      toast.warning("Silakan pilih metode pembayaran terlebih dahulu.");
      return;
    }

    if (detailData?.billType?.payment_input_type === 'FREE') {
      const invalid = Array.from(picked).some((id) => (customAmounts[id] ?? 0) <= 0);
      if (invalid) {
        toast.warning("Nominal pembayaran harus lebih dari Rp 0.");
        return;
      }
    }

    setShowConfirmModal(true);
  };

  const handleExecuteCheckout = () => {
    const items = Array.from(picked);
    if (items.length === 0 || !selectedMethod) return;

    const reqCustomAmounts: Record<string, number> = {};
    if (detailData?.billType?.payment_input_type === 'FREE') {
      items.forEach((id) => {
        reqCustomAmounts[id] = customAmounts[id] ?? 0;
      });
    }

    checkoutMutation.mutate({ 
      installmentIds: items, 
      methodId: selectedMethod.payment_method_id,
      customAmounts: detailData?.billType?.payment_input_type === 'FREE' ? reqCustomAmounts : undefined
    });
  };



  if (isLoadingSantri || isLoadingDetail) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-background">
        <Loader2 className="animate-spin text-primary" size={40} />
      </div>
    );
  }

  if (isError || !bill) {
    return (
      <div className="min-h-screen w-full flex justify-center bg-slate-50 px-5">
        <div className="relative w-full max-w-md min-h-screen bg-slate-50 flex flex-col justify-center items-center py-12">
          <div className="w-full bg-white rounded-[24px] shadow-[0_8px_30px_rgb(0,0,0,0.04)] p-6 text-center flex flex-col items-center">
            <div className="w-14 h-14 rounded-2xl bg-red-50 text-red-500 flex items-center justify-center mb-4">
              <Receipt size={28} />
            </div>
            <Text.H2>Detail Tagihan Tidak Ditemukan</Text.H2>
            <Text.Body className="mt-2 text-slate-500 text-center">
              Gagal memuat rincian tagihan atau data belum tersedia di sistem.
            </Text.Body>
            <div className="w-full mt-6 flex flex-col gap-2.5">
              <button
                type="button"
                onClick={() => refetch()}
                className="w-full py-3 px-4 rounded-xl bg-blue-600 text-white font-semibold text-sm active:scale-95 transition shadow-sm"
              >
                Coba Muat Ulang
              </button>
              <button
                type="button"
                onClick={() => navigate({ to: "/tagihan" })}
                className="w-full py-3 px-4 rounded-xl bg-slate-100 text-slate-700 font-semibold text-sm active:scale-95 transition"
              >
                Kembali ke Tagihan
              </button>
            </div>
          </div>
        </div>
      </div>
    );
  }

  const remaining = Math.max(0, bill.total - bill.paid);
  const isFullyPaid = remaining === 0;
  const isPartial = bill.paid > 0 && !isFullyPaid;

  return (
    <div className="min-h-screen w-full flex justify-center bg-secondary">
      <div className="relative w-full max-w-md min-h-screen bg-background pb-32">
        {/* Header — legacy style */}
        <div className="px-6 pt-12 pb-3 flex items-center gap-3">
          <button
            onClick={() => navigate({ to: "/tagihan" })}
            className="w-10 h-10 rounded-xl bg-secondary border border-border flex items-center justify-center text-foreground active:scale-95 transition"
          >
            <ArrowLeft size={18} />
          </button>
          <div className="min-w-0">
            <p className="text-[11px] text-muted-foreground font-semibold uppercase tracking-wider">
              Tagihan
            </p>
            <p className="text-base font-bold text-foreground truncate">
              Detail {bill.shortName}
            </p>
          </div>
        </div>

        {/* Active santri pill */}
        <div className="px-4 mt-1">
          <ActiveSantriPill />
        </div>

        {/* Bill summary card */}
        <div className="px-4 pt-4">
          <div className="rounded-3xl border border-border bg-card p-4 shadow-[var(--shadow-card)]">
            <div className="flex items-start justify-between gap-3">
              <div className="flex items-center gap-2 min-w-0">
                <span className="w-1 h-5 rounded-full bg-primary shrink-0" />
                <h2 className="text-sm font-semibold text-foreground tracking-tight uppercase truncate">
                  {bill.name}
                </h2>
              </div>
              <span
                className={`shrink-0 inline-flex items-center gap-1 px-3 py-1 rounded-full text-[11px] font-semibold text-white ${
                  isFullyPaid
                    ? "bg-success"
                    : isPartial
                    ? "bg-[oklch(0.78_0.16_75)]"
                    : "bg-[oklch(0.62_0.22_25)]"
                }`}
              >
                {isFullyPaid && <CheckCircle2 size={12} />}
                {isFullyPaid ? "Lunas" : isPartial ? "Proses Bayar" : "Belum Bayar"}
              </span>
            </div>

            <div className="mt-3">
              <p className="text-[11px] text-muted-foreground">Total {bill.shortName}</p>
              <p className="text-2xl font-bold text-foreground tabular-nums">{fmt(bill.total)}</p>
            </div>

            <div className="mt-3 pt-3 border-t border-border grid grid-cols-2 gap-4">
              <div>
                <p className="text-[11px] text-muted-foreground">Sudah Bayar</p>
                <p className="text-sm font-semibold text-foreground tabular-nums">{fmt(bill.paid)}</p>
              </div>
              <div>
                <p className="text-[11px] text-muted-foreground">Belum Bayar</p>
                <p
                  className={`text-sm font-semibold tabular-nums ${
                    isFullyPaid ? "text-success" : "text-[oklch(0.62_0.22_25)]"
                  }`}
                >
                  {fmt(remaining)}
                </p>
              </div>
            </div>
          </div>
        </div>

        {/* Payment Methods Section (2 Columns, directly under Tagihan main card) */}
        <div className="px-4 pt-4">
          <Text.Label className="block mb-2 px-1 text-slate-400">
            METODE PEMBAYARAN
          </Text.Label>

          {isLoadingMethods ? (
            <div className="bg-white rounded-[24px] border border-slate-100 p-6 flex flex-col items-center justify-center gap-2 shadow-[0_8px_30px_rgb(0,0,0,0.04)]">
              <Loader2 className="animate-spin text-blue-600" size={24} />
              <Text.Caption className="text-slate-500 font-semibold not-italic">Memuat metode pembayaran...</Text.Caption>
            </div>
          ) : methods.length === 0 ? (
            <div className="bg-white rounded-[24px] border border-slate-100 p-6 text-center shadow-[0_8px_30px_rgb(0,0,0,0.04)]">
              <Text.Caption className="text-slate-400 not-italic">Tidak ada metode pembayaran tersedia untuk tagihan ini.</Text.Caption>
            </div>
          ) : (
            <div className="flex flex-col gap-2.5">
              {methods.map((m: any) => {
                const Icon = m.icon;
                const isActive = method === m.id;
                return (
                  <button
                    key={m.id}
                    type="button"
                    onClick={() => setMethod(m.id)}
                    className={`relative flex items-center justify-between p-3.5 rounded-[22px] transition-all text-left border-2 ${
                      isActive
                        ? "border-blue-600 bg-blue-50/50 shadow-[0_8px_30px_rgb(37,99,235,0.10)] ring-1 ring-blue-600/30"
                        : "border-slate-100 bg-white hover:bg-slate-50/80 shadow-[0_8px_30px_rgb(0,0,0,0.04)]"
                    }`}
                  >
                    {/* Left: Icon + (Title & Subtitle aligned vertically) */}
                    <div className="flex items-center gap-3 min-w-0 flex-1 pr-2">
                      <div
                        className={`w-10 h-10 rounded-[14px] flex items-center justify-center shrink-0 transition-all ${
                          isActive
                            ? "bg-blue-600 text-white shadow-xs"
                            : "bg-slate-100 text-blue-600"
                        }`}
                      >
                        <Icon size={18} strokeWidth={2} />
                      </div>

                      <div className="flex-1 min-w-0">
                        <Text.Body className="font-bold text-slate-900 leading-tight text-sm truncate">
                          {m.label}
                        </Text.Body>
                        <Text.Caption className="text-[11px] text-slate-500 mt-0.5 line-clamp-1 leading-snug not-italic block truncate">
                          {m.desc} · {m.fee === 0 ? "Gratis" : `Biaya ${fmt(m.fee)}`}
                        </Text.Caption>
                      </div>
                    </div>

                    {/* Right: Radio Selection Indicator */}
                    <div
                      className={`w-5 h-5 rounded-full border-2 flex items-center justify-center transition-all shrink-0 ${
                        isActive ? "border-blue-600 bg-blue-600" : "border-slate-300 bg-white"
                      }`}
                    >
                      {isActive && <div className="w-2 h-2 rounded-full bg-white" />}
                    </div>
                  </button>
                );
              })}
            </div>
          )}

          <div className="mt-2.5 flex items-center gap-2 text-[11px] text-slate-400 px-1">
            <ShieldCheck size={14} className="text-emerald-600 shrink-0" />
            <Text.Caption className="not-italic text-slate-500">Transaksi dijamin aman & terenkripsi.</Text.Caption>
          </div>
        </div>

        {/* Installments Detail List */}
        <div className="px-5 pt-2">
          <div className="mt-5">
            <div className="flex items-center gap-3">
              <h3 className="text-base font-bold text-foreground">
                Detail {bill.shortName}
              </h3>
              {bill.academicYear && (
                <span className="px-3 py-1 rounded-full bg-primary text-white text-[11px] font-bold tracking-tight shadow-sm">
                  {bill.academicYear}
                </span>
              )}
            </div>

            {unpaid.length > 0 && (
              <button
                onClick={togglePickAll}
                className="mt-4 flex items-center gap-3 px-1"
              >
                <CheckBox checked={allUnpaidPicked} />
                <span className="text-sm font-bold text-foreground">Bayar Semua</span>
              </button>
            )}

            <div className="mt-4 space-y-3">
              {bill.installments.map((it) => {
                const checked = picked.has(it.id);
                const isInstallmentPaid = it.paid;
                const isInstallmentPending = it.isPendingConfirmation || it.isPendingPayment;
                
                const idx = unpaid.findIndex((item: any) => item.id === it.id);
                const isOrderDisabled = idx !== -1 && idx > 0 && !picked.has(unpaid[idx - 1].id);
                const isRowDisabled = isInstallmentPaid || isInstallmentPending || isOrderDisabled;
                const isHighlighted = highlightedRowId === it.id;

                return (
                  <div
                    key={it.id}
                    onClick={() => {
                      if (isInstallmentPending) {
                        if (it.pendingTransactionId) {
                          navigate({ to: "/pembayaran/$payId", params: { payId: String(it.pendingTransactionId) } });
                        }
                        return;
                      }
                      if (isRowDisabled) {
                        if (isOrderDisabled) {
                          const prevItem = idx > 0 ? unpaid[idx - 1] : null;
                          toast.warning(`Harap pilih tagihan ${prevItem?.label || "sebelumnya"} terlebih dahulu.`);
                        }
                        return;
                      }
                      togglePick(it.id);
                    }}
                    role={isRowDisabled ? undefined : "button"}
                    className={`relative flex flex-col pl-4 pr-3 py-3.5 rounded-2xl bg-secondary/70 border transition ${
                      isHighlighted
                        ? "border-primary ring-2 ring-primary/60 shadow-[0_0_15px_rgba(37,99,235,0.25)]"
                        : !it.paid && !isInstallmentPending && checked
                        ? "border-primary ring-1 ring-primary/40"
                        : "border-border"
                    } ${isRowDisabled ? "opacity-60 cursor-not-allowed" : "cursor-pointer active:scale-[0.99]"}`}
                  >
                    <span
                      className={`absolute left-0 top-3 bottom-3 w-1 rounded-r-full ${
                        it.paid 
                          ? "bg-success" 
                          : it.isPendingConfirmation 
                          ? "bg-blue-600" 
                          : it.isPendingPayment
                          ? "bg-amber-500"
                          : "bg-primary"
                      }`}
                    />

                    <div className="flex items-center gap-3 w-full">
                      <span className="shrink-0">
                        <CheckBox checked={it.paid || checked} disabled={isRowDisabled} isHighlighted={isHighlighted} />
                      </span>

                      <div className="flex-1 min-w-0">
                        {it.label && (
                          <p className="text-[11px] font-bold text-primary tracking-tight mb-1">{toTitleCase(it.label)}</p>
                        )}
                        <p className="text-base font-bold text-foreground tabular-nums leading-tight">{fmt(it.amount)}</p>
                        {it.paidAmount > 0 && !it.paid && (
                          <div className="flex items-center gap-2 mt-0.5 flex-wrap">
                            <p className="text-[10px] text-muted-foreground">Sisa dari {fmt(it.originalAmount)}</p>
                            <a
                              href={`/ct-mobile/bill-receipt/${it.id}`}
                              target="_blank"
                              onClick={(e) => e.stopPropagation()}
                              className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold"
                            >
                              <Download size={10} />
                              <span>Kuitansi #1</span>
                            </a>
                          </div>
                        )}
                        {it.paid && it.isGrandfathered && (
                          <p className="text-[11px] font-bold text-emerald-600 mt-0.5">
                            Tarif Terkunci (Lunas)
                          </p>
                        )}
                        {!it.paid && it.extraAmount > 0 && (
                          <p className="text-[11px] font-bold text-blue-600 mt-0.5">
                            Pokok {Math.round(it.baseAmount / 1000)}rb + Extra {Math.round(it.extraAmount / 1000)}rb
                          </p>
                        )}
                      </div>

                      {it.paid ? (
                        <div className="shrink-0 flex items-center gap-2">
                          <a
                            href={`/ct-mobile/bill-receipt/${it.id}`}
                            target="_blank"
                            className="flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-emerald-700 bg-emerald-50 hover:bg-emerald-100 hover:text-emerald-800 transition-all border border-emerald-200 shadow-[0_2px_8px_rgb(16,185,129,0.15)] font-bold text-xs active:scale-95"
                            title="Download Kuitansi"
                            onClick={(e) => e.stopPropagation()}
                          >
                            <Download size={14} strokeWidth={3} />
                            <span>{it.paidTransactionsCount > 1 ? `Unduh Kuitansi (${it.paidTransactionsCount} Slip)` : "Unduh Kuitansi"}</span>
                          </a>
                          <span className="px-5 py-2.5 rounded-xl bg-success text-white text-xs font-bold shadow-sm">
                            Lunas
                          </span>
                        </div>
                      ) : it.isPendingConfirmation ? (
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            if (it.pendingTransactionId) {
                              navigate({ to: "/pembayaran/$payId", params: { payId: String(it.pendingTransactionId) } });
                            }
                          }}
                          className="shrink-0 px-3 py-2 rounded-xl bg-blue-100 text-blue-800 text-xs font-bold border border-blue-200 active:scale-95 transition"
                          title="Klik untuk melihat transaksi verifikasi"
                        >
                          Menunggu Verifikasi
                        </button>
                      ) : it.isPendingPayment ? (
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            if (it.pendingTransactionId) {
                              navigate({ to: "/pembayaran/$payId", params: { payId: String(it.pendingTransactionId) } });
                            }
                          }}
                          className="shrink-0 px-3 py-2 rounded-xl bg-amber-100 text-amber-800 text-xs font-bold border border-amber-200 active:scale-95 transition"
                          title="Klik untuk mengunggah bukti bayar"
                        >
                          Menunggu Bukti Bayar
                        </button>
                      ) : (
                        <button
                          onClick={(e) => {
                            e.stopPropagation();
                            if (isRowDisabled) {
                              if (isOrderDisabled) {
                                const prevItem = idx > 0 ? unpaid[idx - 1] : null;
                                toast.warning(`Harap pilih tagihan ${prevItem?.label || "sebelumnya"} terlebih dahulu.`);
                              }
                              return;
                            }
                            handleOpenCheckoutModal(it.id);
                          }}
                          disabled={isRowDisabled || checkoutMutation.isPending || (checked && (customAmounts[it.id] ?? 0) <= 0)}
                          className="shrink-0 px-4 py-2.5 rounded-xl text-xs font-bold text-primary-foreground shadow-[var(--shadow-soft)] active:scale-95 transition flex items-center justify-center min-w-[100px]"
                          style={{ background: "var(--gradient-card)" }}
                        >
                          {checkoutMutation.isPending ? <Loader2 className="animate-spin" size={14} /> : "Bayar Sekarang"}
                        </button>
                      )}
                    </div>

                    {/* Custom Amount input field for FREE input type */}
                    {detailData?.billType?.payment_input_type === 'FREE' && checked && (
                      <div className="mt-3 pt-3 border-t border-border w-full" onClick={(e) => e.stopPropagation()}>
                        {/* Segment selector Lunas / Angsur */}
                        <div className="flex gap-2 mb-3">
                          <button
                            type="button"
                            onClick={() => {
                              setPaymentOptions(prev => ({ ...prev, [it.id]: 'LUNAS' }));
                              setCustomAmounts(prev => ({ ...prev, [it.id]: it.amount }));
                            }}
                            className={`flex-1 py-2 text-xs font-bold rounded-xl border transition ${
                              paymentOptions[it.id] !== 'ANGSUR'
                                ? "bg-primary text-white border-primary shadow-sm"
                                : "bg-secondary text-slate-600 border-border hover:bg-slate-100"
                            }`}
                          >
                            Lunas
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              setPaymentOptions(prev => ({ ...prev, [it.id]: 'ANGSUR' }));
                            }}
                            className={`flex-1 py-2 text-xs font-bold rounded-xl border transition ${
                              paymentOptions[it.id] === 'ANGSUR'
                                ? "bg-primary text-white border-primary shadow-sm"
                                : "bg-secondary text-slate-600 border-border hover:bg-slate-100"
                            }`}
                          >
                            Angsur
                          </button>
                        </div>

                        {paymentOptions[it.id] === 'ANGSUR' && (
                          <>
                            <Text.Label className="block mb-1">
                              Nominal Cicilan / Angsuran
                            </Text.Label>
                            <div className="relative flex items-center mt-1.5">
                              <span className="absolute left-3.5 text-slate-500 font-semibold text-sm">Rp</span>
                              <input
                                type="text"
                                value={formatThousand(customAmounts[it.id])}
                                onChange={(e) => {
                                  const clean = e.target.value.replace(/\D/g, "");
                                  const numVal = clean === "" ? 0 : parseInt(clean);
                                  const val = Math.min(it.amount, Math.max(0, numVal));
                                  setCustomAmounts(prev => ({
                                    ...prev,
                                    [it.id]: val
                                  }));
                                }}
                                className="w-full pl-9 pr-3 py-2 bg-background border border-border rounded-xl font-bold text-foreground text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary/40"
                                placeholder="Masukkan nominal"
                              />
                            </div>
                            {((customAmounts[it.id] ?? 0) <= 0) && (
                              <Text.Caption className="text-red-600 mt-1 block font-semibold not-italic">
                                Nominal harus lebih dari Rp 0
                              </Text.Caption>
                            )}
                            {(customAmounts[it.id] > 0 && customAmounts[it.id] < it.amount) && (
                              <Text.Caption className="text-emerald-600 mt-1 block font-semibold not-italic">
                                Sisa Angsuran akan menjadi {fmt(it.amount - customAmounts[it.id])}
                              </Text.Caption>
                            )}
                          </>
                        )}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        </div>
        {unpaid.length > 0 && (
          <div className="fixed bottom-0 left-1/2 -translate-x-1/2 w-full max-w-md px-3 pb-3 pt-2 bg-gradient-to-t from-background via-background to-background/0 z-40">
            <div className="rounded-xl border border-border bg-card shadow-[var(--shadow-card)] px-3 py-2 flex items-center gap-3">
              <div className="min-w-0 flex-1">
                <p className="text-[9px] text-muted-foreground font-semibold uppercase tracking-wider leading-none">
                  Total · {picked.size}/{unpaid.length}
                </p>
                <p className="text-base font-extrabold text-foreground leading-tight mt-0.5">
                  {fmt(pickedTotal)}
                </p>
              </div>
              <button
                onClick={() => handleOpenCheckoutModal()}
                disabled={checkoutMutation.isPending}
                className="shrink-0 px-5 py-2.5 rounded-xl text-primary-foreground font-bold text-sm shadow-[var(--shadow-glow)] disabled:opacity-50 transition active:scale-[0.98] flex items-center justify-center min-w-[120px]"
                style={{ background: "var(--gradient-card)" }}
              >
                {checkoutMutation.isPending ? <Loader2 className="animate-spin" size={18} /> : "Lanjutkan"}
              </button>
            </div>
          </div>
        )}

        {/* Modal Konfirmasi Pembayaran */}
        {showConfirmModal && (
          <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-5 animate-in fade-in">
            <div className="bg-background rounded-[24px] border border-border shadow-[0_8px_30px_rgb(0,0,0,0.08)] w-full max-w-sm p-6 flex flex-col animate-in zoom-in-95 duration-200">
              {/* Modal Header */}
              <div className="flex items-center justify-between pb-3 border-b border-border">
                <div className="flex items-center gap-2.5">
                  <div className="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <Receipt size={20} strokeWidth={2.5} />
                  </div>
                  <div>
                    <Text.H2 className="text-base font-extrabold text-foreground leading-tight">Konfirmasi Pembayaran</Text.H2>
                    <Text.Caption className="text-muted-foreground not-italic text-[11px]">Rincian tagihan terpilih</Text.Caption>
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() => setShowConfirmModal(false)}
                  className="w-8 h-8 rounded-full bg-secondary flex items-center justify-center text-muted-foreground hover:text-foreground active:scale-90 transition"
                >
                  <X size={16} />
                </button>
              </div>

              {/* Selected Items List */}
              <div className="mt-4 max-h-56 overflow-y-auto space-y-2 pr-1">
                <Text.Label className="block text-slate-400 mb-1">ITEM TAGIHAN ({picked.size})</Text.Label>
                {bill.installments
                  .filter((it: any) => picked.has(it.id))
                  .map((it: any) => {
                    const amt = detailData?.billType?.payment_input_type === 'FREE'
                      ? (customAmounts[it.id] ?? it.amount)
                      : it.amount;
                    return (
                      <div key={it.id} className="p-3 rounded-2xl bg-secondary/60 border border-border flex items-center justify-between gap-3">
                        <div className="min-w-0 flex-1">
                          <p className="text-xs font-bold text-foreground truncate">{it.label || bill.name}</p>
                          <p className="text-[10px] text-muted-foreground">Tahun Ajaran {bill.academicYear}</p>
                        </div>
                        <p className="text-xs font-extrabold text-foreground tabular-nums shrink-0">{fmt(amt)}</p>
                      </div>
                    );
                  })}
              </div>

              {/* Selected Payment Method */}
              {selectedMethod && (
                <div className="mt-4 p-3 rounded-2xl bg-blue-50/50 border border-blue-100 flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <Text.Label className="text-blue-600 font-bold text-[10px]">METODE PEMBAYARAN</Text.Label>
                    <p className="text-xs font-bold text-slate-800 truncate mt-0.5">{selectedMethod.label}</p>
                  </div>
                  <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 shrink-0">
                    {selectedMethod.fee === 0 ? "Gratis" : fmt(selectedMethod.fee)}
                  </span>
                </div>
              )}

              {/* Total Amount */}
              <div className="mt-4 pt-3 border-t border-border flex items-center justify-between">
                <div>
                  <Text.Label className="text-slate-400">TOTAL BAYAR</Text.Label>
                  <Text.Caption className="text-muted-foreground not-italic text-[10px]">Termasuk semua item</Text.Caption>
                </div>
                <Text.Amount className="text-xl font-extrabold text-emerald-600 tabular-nums">
                  {fmt(pickedTotal)}
                </Text.Amount>
              </div>

              {/* Actions: Batal & Lanjutkan */}
              <div className="mt-6 grid grid-cols-2 gap-3 w-full">
                <button
                  type="button"
                  onClick={() => setShowConfirmModal(false)}
                  className="py-3 px-4 rounded-[24px] border border-border text-slate-700 font-bold text-sm hover:bg-slate-50 active:scale-95 transition"
                >
                  Batal
                </button>
                <button
                  type="button"
                  onClick={handleExecuteCheckout}
                  disabled={checkoutMutation.isPending}
                  className="py-3 px-4 rounded-[24px] text-white font-bold text-sm shadow-[0_8px_30px_rgb(37,99,235,0.25)] active:scale-95 transition flex items-center justify-center gap-2 disabled:opacity-50"
                  style={{ background: "var(--gradient-card)" }}
                >
                  {checkoutMutation.isPending ? (
                    <>
                      <Loader2 className="animate-spin" size={16} />
                      <span>Memproses...</span>
                    </>
                  ) : (
                    <span>Lanjutkan</span>
                  )}
                </button>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

function CheckBox({ checked, disabled, isHighlighted }: { checked: boolean; disabled?: boolean; isHighlighted?: boolean }) {
  return (
    <span
      className={`w-6 h-6 rounded-md border-2 flex items-center justify-center transition-all duration-300 ${
        isHighlighted
          ? "ring-4 ring-primary/50 border-primary scale-110 animate-pulse bg-primary/20"
          : checked
          ? disabled
            ? "bg-success border-success"
            : "bg-primary border-primary"
          : "bg-transparent border-muted-foreground/40"
      }`}
    >
      {checked && <Check size={14} className="text-white" strokeWidth={3} />}
    </span>
  );
}

function ActiveSantriPill() {
  const { active } = useSantri();
  return (
    <div
      className="relative overflow-hidden rounded-3xl p-4 text-primary-foreground shadow-[var(--shadow-glow)]"
      style={{ background: "var(--gradient-hero)" }}
    >
      <div className="absolute -top-12 -right-8 w-40 h-40 rounded-full bg-white/10 blur-3xl" />
      <div className="absolute -bottom-10 -left-6 w-32 h-32 rounded-full bg-white/5 blur-2xl" />

      <div className="relative flex items-center gap-3">
        <div className="w-12 h-12 rounded-2xl bg-white/15 border border-white/20 backdrop-blur text-primary-foreground flex items-center justify-center shrink-0 font-bold shadow-[var(--shadow-soft)]">
          {active?.initials}
        </div>
        <div className="min-w-0 flex-1">
          <p className="text-[10px] uppercase tracking-widest text-white/70 font-semibold">
            Nama Siswa / Santri
          </p>
          <p className="text-sm font-extrabold text-white truncate leading-tight mt-0.5">
            {active?.name?.toUpperCase()}
          </p>
          <p className="text-[11px] text-white/70 mt-0.5">
            {active?.jenjang} · Kelas {active?.className} · ••{active?.cardSuffix}
          </p>
        </div>
        <SantriSwitcherTrigger>
          <span className="px-2.5 py-1 rounded-full bg-white/15 border border-white/20 text-[10px] font-semibold backdrop-blur flex items-center gap-1 shrink-0">
            Ganti
          </span>
        </SantriSwitcherTrigger>
      </div>
    </div>
  );
}
