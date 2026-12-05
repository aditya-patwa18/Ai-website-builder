import { BotIcon, SparklesIcon, UserIcon } from 'lucide-react'
import React, { useEffect, useRef } from 'react'
import PromptInput from './PromptInput'

const ChatPanel = ({messages, onSend, loading}) => {

    const bottomRef = useRef(null)

    useEffect(()=>{
        bottomRef.current?.scrollIntoView({behavior: "auto"})
    },[messages, loading])

  return (
    <div className="flex flex-col h-full bg-white">
         {/* Messages */}
         <div className="flex-1 overflow-y-auto p-3.5 space-y-3.5 hide-scrollbar">
            {messages.length === 0 && (
                <div className="flex items-center justify-center h-full px-4">
                   <p className="text-zinc-400 text-xs text-center leading-relaxed">
                     Ask for any change — e.g. &ldquo;Update our opening hours&rdquo; or &ldquo;Make the hero warmer&rdquo;.
                   </p>
                </div>
            )}

            {messages.map((msg, i)=>(
                <div
                  key={i}
                  className={`rounded-xl p-3 ${
                    msg.role === "user"
                      ? "bg-zinc-100/90 border border-zinc-200/70"
                      : "bg-white border border-zinc-100"
                  }`}
                >
                    <div className="flex gap-2.5 items-start">
                        <div className={`shrink-0 w-6 h-6 rounded-lg flex items-center justify-center mt-0.5 ${
                          msg.role === "user" ? "bg-white border border-zinc-200" : "bg-zinc-900 text-white"
                        }`}>
                            {msg.role === "user" ? (
                                <UserIcon size={12} className='text-zinc-700'/>
                            ) : (
                                <SparklesIcon size={12} className="text-white"/>
                            )}
                        </div>
                        <div className="flex-1 min-w-0">
                             <p className="text-[11px] font-semibold text-zinc-500 mb-1">
                                {msg.role === "user" ? "You" : "Studio Assistant"}
                            </p>
                            <div className="text-[13px] text-zinc-700 leading-relaxed whitespace-pre-wrap wrap-break-word space-y-1.5">
                                {msg.content.split("- `/").map((text, idx)=>(
                                    <span key={idx} className="block">
                                        <span className={idx === 0 ? "hidden" : "font-mono text-xs text-zinc-500"}>- `/</span>
                                        {text}
                                    </span>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            ))}

            {loading && (
                <div className="rounded-xl p-3 bg-white border border-zinc-100">
                    <div className="flex gap-2.5 items-start">
                        <div className="shrink-0 w-6 h-6 rounded-lg flex items-center justify-center mt-0.5 bg-zinc-900 text-white">
                            <BotIcon size={12}/>
                        </div>
                        <div className='flex-1'>
                            <p className="text-[11px] font-semibold text-zinc-500 mb-2">Studio Assistant</p>
                            <div className='dot-loader'>
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                        </div>
                    </div>
                </div>
            )}
            <div ref={bottomRef}/>
         </div>

         {/* Input */}
         <div className="p-3 border-t border-zinc-200 bg-zinc-50/50">
            <PromptInput onSubmit={onSend} loading={loading} placeholder='Ask for a change...' autoFocus/>
         </div>
    </div>
  )
}

export default ChatPanel
