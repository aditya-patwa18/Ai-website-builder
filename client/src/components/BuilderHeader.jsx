import { ArrowLeftIcon, Code2Icon, DownloadIcon, ExternalLinkIcon, EyeIcon, GlobeIcon, Loader2Icon } from 'lucide-react'
import React from 'react'

const BuilderHeader = ({
    projectName,
    version,
    showCode,
    publishing,
    onToggleShowCode,
    onOpenPreview,
    onPublish,
    onDownload,
    onBack,
    onLogout,
}) => {
  return (
    <header className="h-13 shrink-0 flex items-center justify-between px-4 border-b border-zinc-200 bg-white">
        <div className="flex items-center gap-2.5 min-w-0">
            <button onClick={onBack} title="Back to projects" className='p-1.5 rounded-lg text-zinc-500 hover:text-zinc-950 hover:bg-zinc-100 cursor-pointer transition'>
                <ArrowLeftIcon size={16} />
            </button>
            <div className="w-6 h-6 rounded-md bg-zinc-900 flex items-center justify-center shrink-0">
              <img src="/logo.svg" alt="" className="size-3.5" />
            </div>
            <span className="text-sm font-semibold text-zinc-900 truncate max-w-38 md:max-w-60">{projectName}</span>
            <span className="text-[11px] px-2 py-0.5 rounded-full bg-zinc-100 text-zinc-600 font-medium border border-zinc-200/70">v{version}</span>
        </div>

        <div className="flex items-center gap-2">
            <button onClick={onToggleShowCode}
            className={`inline-flex items-center justify-center gap-1.5 py-1.5 px-3 border border-zinc-200 text-xs font-medium rounded-lg cursor-pointer transition ${showCode ? "bg-zinc-100 text-zinc-900 border-zinc-300" : "bg-white text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900"}`}>
                {showCode ? (
                    <>
                    <EyeIcon size={13}/> Preview
                    </>
                ) : (
                    <>
                    <Code2Icon size={13}/> Code
                    </>
                )}
            </button>

            <button onClick={onOpenPreview}
            className='hidden sm:inline-flex items-center justify-center gap-1.5 py-1.5 px-3 border border-zinc-200 text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900 text-xs font-medium rounded-lg cursor-pointer bg-white transition'>
                <ExternalLinkIcon size={13} /> Open Preview
            </button>

            <button onClick={onDownload}
            className='hidden md:inline-flex items-center justify-center gap-1.5 py-1.5 px-3 border border-zinc-200 text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900 text-xs font-medium rounded-lg cursor-pointer bg-white transition'>
                <DownloadIcon size={13} /> Export
            </button>

            <button onClick={onPublish} disabled={publishing}
            className='inline-flex items-center justify-center gap-1.5 py-1.5 px-3.5 bg-zinc-900 hover:bg-zinc-800 text-white text-xs font-medium rounded-lg cursor-pointer disabled:opacity-50 transition shadow-2xs'>
                {publishing ? <Loader2Icon size={13} className="animate-spin"/> : <GlobeIcon size={13}/>} Publish
            </button>

            <button onClick={onLogout}
            className='inline-flex items-center justify-center gap-1.5 py-1.5 px-2.5 text-zinc-500 hover:text-zinc-900 hover:bg-zinc-100 text-xs font-medium rounded-lg cursor-pointer bg-transparent transition'>
                Sign out
            </button>
        </div>
    </header>
  )
}

export default BuilderHeader
