import React from 'react'
import { CheckCircle2Icon } from 'lucide-react'

const LoginLeft = () => {
  return (
    <div className="hidden lg:flex lg:w-2/5 bg-[#FAFAFA] border-r border-zinc-200/80 flex-col justify-between p-12 shrink-0 select-none">
      <div className="flex items-center gap-2.5">
        <div className="w-8 h-8 rounded-lg bg-zinc-900 flex items-center justify-center">
          <img src="/logo.svg" alt="Logo" className="size-4.5" />
        </div>
        <span className="text-xl font-semibold tracking-tight text-zinc-900">BuilderAI</span>
      </div>

      <div className="max-w-sm">
        <p className="text-xs font-semibold uppercase tracking-wider text-zinc-400 mb-3">
          Website Studio
        </p>
        <h2 className="text-3xl text-zinc-950 font-semibold leading-snug mb-4 tracking-tight">
          Turn what you have into a website you&apos;re proud of.
        </h2>
        <p className="text-sm text-zinc-500 leading-relaxed mb-8">
          Share your business name, links, PDFs, price lists, or photos. We verify every detail and build a ready-to-publish site.
        </p>

        <ul className="space-y-3 text-xs text-zinc-600">
          <li className="flex items-center gap-2.5">
            <CheckCircle2Icon size={15} className="text-emerald-600 shrink-0" />
            <span>Grounded in your real facts — never invented</span>
          </li>
          <li className="flex items-center gap-2.5">
            <CheckCircle2Icon size={15} className="text-emerald-600 shrink-0" />
            <span>Edit code, chat, or regenerate any section</span>
          </li>
          <li className="flex items-center gap-2.5">
            <CheckCircle2Icon size={15} className="text-emerald-600 shrink-0" />
            <span>Publish to a live public URL in one click</span>
          </li>
        </ul>
      </div>

      <p className="text-zinc-400 text-xs">
        &copy; {new Date().getFullYear()} BuilderAI
      </p>
    </div>
  )
}

export default LoginLeft
