import React, { useState } from "react";
import { AlertTriangleIcon, Building2Icon, CheckCircle2Icon, GlobeIcon, Loader2Icon, ShieldAlertIcon } from "lucide-react";

export default function ClarificationPanel({ project, onResolve, loading }) {
    const ctx = project?.businessContext || {};
    const disambiguation = ctx.disambiguation || [];
    const conflicts = ctx.conflicts || [];
    const blockedSources = ctx.blockedSources || [];
    const pendingQuestions = ctx.pendingQuestions || [];

    const [selectedBusiness, setSelectedBusiness] = useState(
        disambiguation.length > 0 ? disambiguation[0] : null
    );
    const [resolvedConflicts, setResolvedConflicts] = useState(() => {
        const init = {};
        conflicts.forEach((c) => {
            if (c.values && c.values.length > 0) {
                init[c.field] = c.values[0].value;
            }
        });
        return init;
    });
    const [manualFacts, setManualFacts] = useState("");

    const handleSubmit = (e) => {
        e.preventDefault();
        onResolve({
            selectedBusiness,
            resolvedConflicts,
            manualFacts,
        });
    };

    return (
        <div className="h-full w-full bg-[#FAFAFA] flex items-start justify-center p-6 md:p-10 overflow-y-auto">
            <form
                onSubmit={handleSubmit}
                className="max-w-2xl w-full my-auto bg-white border border-zinc-200/90 rounded-2xl p-6 md:p-8 shadow-sm space-y-6"
            >
                <div className="flex items-start gap-3.5 pb-4 border-b border-zinc-100">
                    <div className="p-2.5 rounded-xl bg-amber-50 border border-amber-200/60 text-amber-600 shrink-0">
                        <AlertTriangleIcon size={18} />
                    </div>
                    <div>
                        <h2 className="text-lg font-semibold text-zinc-900 tracking-tight">
                            Let&apos;s verify your business details
                        </h2>
                        <p className="text-sm text-zinc-500 mt-0.5 leading-relaxed">
                            We never guess or invent business information. Confirm the items below so your website only displays accurate facts.
                        </p>
                    </div>
                </div>

                {/* Multiple businesses with the same name */}
                {disambiguation.length > 0 && (
                    <div className="space-y-3">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-zinc-500">
                            <Building2Icon size={14} />
                            <span>Multiple Businesses Found — Which One Is Yours?</span>
                        </div>
                        <div className="space-y-2.5">
                            {disambiguation.map((cand) => {
                                const isSelected = selectedBusiness?.id === cand.id;
                                return (
                                    <label
                                        key={cand.id}
                                        className={`block p-4 rounded-xl border cursor-pointer transition ${
                                            isSelected
                                                ? "border-zinc-900 bg-zinc-50/80 ring-1 ring-zinc-900"
                                                : "border-zinc-200 hover:border-zinc-300 bg-white"
                                        }`}
                                    >
                                        <div className="flex items-start gap-3">
                                            <input
                                                type="radio"
                                                name="selectedBusiness"
                                                checked={isSelected}
                                                onChange={() => setSelectedBusiness(cand)}
                                                className="mt-1 accent-zinc-900"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-medium text-zinc-900">{cand.name}</p>
                                                <p className="text-xs text-zinc-500 mt-1 leading-relaxed line-clamp-2">{cand.snippet}</p>
                                                <p className="text-[11px] text-zinc-600 font-medium mt-1.5 truncate flex items-center gap-1">
                                                    <GlobeIcon size={11} className="text-zinc-400" /> {cand.domain}
                                                </p>
                                            </div>
                                        </div>
                                    </label>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Sources that disagree */}
                {conflicts.length > 0 && (
                    <div className="space-y-3">
                        <div className="text-xs font-semibold uppercase tracking-wider text-zinc-500">
                            Conflicting Details Found Across Sources
                        </div>
                        {conflicts.map((conflict) => (
                            <div key={conflict.field} className="p-4 rounded-xl bg-zinc-50 border border-zinc-200/80 space-y-2.5">
                                <p className="text-sm font-medium text-zinc-900">
                                    Which {conflict.label} should we display?
                                </p>
                                <div className="space-y-2">
                                    {conflict.values.map((opt, idx) => (
                                        <label
                                            key={idx}
                                            className="flex items-center justify-between gap-3 p-3 rounded-lg bg-white border border-zinc-200 cursor-pointer hover:border-zinc-400 transition"
                                        >
                                            <div className="flex items-center gap-2.5">
                                                <input
                                                    type="radio"
                                                    name={`conflict_${conflict.field}`}
                                                    checked={resolvedConflicts[conflict.field] === opt.value}
                                                    onChange={() =>
                                                        setResolvedConflicts((prev) => ({
                                                            ...prev,
                                                            [conflict.field]: opt.value,
                                                        }))
                                                    }
                                                    className="accent-zinc-900"
                                                />
                                                <span className="text-sm font-medium text-zinc-900">{opt.value}</span>
                                            </div>
                                            <span className="text-[11px] text-zinc-400 truncate max-w-[220px]">
                                                From {opt.source}
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {/* Blocked social sites */}
                {blockedSources.length > 0 && (
                    <div className="p-4 rounded-xl bg-amber-50/60 border border-amber-200/80 space-y-1.5">
                        <div className="flex items-center gap-2 text-xs font-semibold text-amber-800 uppercase tracking-wider">
                            <ShieldAlertIcon size={14} />
                            <span>Some Links Blocked Automated Reading</span>
                        </div>
                        <ul className="text-xs text-amber-800/90 space-y-1 list-disc list-inside leading-relaxed">
                            {blockedSources.map((b, i) => (
                                <li key={i}>
                                    <span className="font-medium">{b.label}</span>: {b.reason}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {/* Missing info / manual facts */}
                <div className="space-y-2">
                    <label className="block text-xs font-semibold uppercase tracking-wider text-zinc-500">
                        Additional Verified Details <span className="font-normal normal-case text-zinc-400">(optional)</span>
                    </label>
                    {pendingQuestions.length > 0 && (
                        <p className="text-xs text-zinc-500 leading-relaxed">{pendingQuestions[0]}</p>
                    )}
                    <textarea
                        rows={3}
                        value={manualFacts}
                        onChange={(e) => setManualFacts(e.target.value)}
                        placeholder="Paste any bio, opening hours, street address, phone number, or services from blocked social pages..."
                        className="w-full rounded-xl border border-zinc-200 bg-zinc-50/70 focus:bg-white p-3.5 text-sm text-zinc-900 placeholder:text-zinc-400 outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 transition"
                    />
                </div>

                <div className="flex items-center justify-end pt-2 border-t border-zinc-100">
                    <button
                        type="submit"
                        disabled={loading}
                        className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-zinc-900 text-white text-sm font-medium hover:bg-zinc-800 disabled:opacity-50 cursor-pointer transition shadow-xs"
                    >
                        {loading ? <Loader2Icon size={16} className="animate-spin" /> : <CheckCircle2Icon size={16} />}
                        Confirm &amp; Build Website
                    </button>
                </div>
            </form>
        </div>
    );
}
