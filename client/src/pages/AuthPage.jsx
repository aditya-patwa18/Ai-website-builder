import React, { useState } from 'react'
import LoginLeft from '../components/LoginLeft';
import { Link, useNavigate } from 'react-router-dom';
import { EyeIcon, EyeOffIcon, Loader2Icon } from 'lucide-react';
import { useAppContext } from '../context/useAppContext';

const AuthPage = ({mode}) => {

  const {login, register} = useAppContext()
  const navigate = useNavigate()

  const [error, setError] = useState("")
  const [loading, setLoading] = useState(false)
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);

  const isLogin = mode === "login";

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError("")
    setLoading(true)

    try {
      if(mode === "login"){
        await login(email, password)
      }else{
        await register(name, email, password)
      }
      navigate("/")
    } catch (err) {
      setError(err.message || (mode === "login" ? "Invalid email or password" : "Registration failed"));
    }finally{
      setLoading(false)
    }
  }

  return (
    <div className="min-h-screen bg-white flex text-zinc-900 font-sans">
      {/* Left Panel - Branding */}
      <LoginLeft />

      {/* Right Panel - Form */}
      <div className="flex-1 flex items-center justify-center p-8">
        <div className="w-full max-w-sm">
          
          <div className="mb-10">
            <h1 className="text-3xl font-medium tracking-tight text-zinc-900 mb-1.5 font-sans">{isLogin ? "Sign in" : "Create an account"}</h1>
            <p className='text-sm text-zinc-400'>
              {isLogin ? "Enter your credentials to access your website builder." : "Get started by entering your registration details."}
            </p>
          </div>

        {error && <div className='mb-6 p-3 border border-red-200 bg-red-50 text-red-700 text-xs rounded'>{error}</div>}

        <form className='space-y-4' onSubmit={handleSubmit}>
          {!isLogin && (
            <div>
              <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                Full Name
              </label>
              <input type="text" value={name} onChange={(e)=>setName(e.target.value)} required className='w-full px-3.5 py-2.5 rounded-xl border border-zinc-200 bg-zinc-50/70 focus:bg-white focus:outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 text-sm text-zinc-900 placeholder-zinc-400 transition' placeholder='John Doe'/>
            </div>
          )}
          <div>
              <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                Email Address
              </label>
              <input type="email" value={email} onChange={(e)=>setEmail(e.target.value)} required className='w-full px-3.5 py-2.5 rounded-xl border border-zinc-200 bg-zinc-50/70 focus:bg-white focus:outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 text-sm text-zinc-900 placeholder-zinc-400 transition' placeholder="you@example.com"/>
            </div>

            <div>
              <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                Password
              </label>
              <div className='relative'>
                  <input type={showPassword ? "text" : "password"} value={password} onChange={(e)=>setPassword(e.target.value)} required className='w-full px-3.5 py-2.5 pr-10 rounded-xl border border-zinc-200 bg-zinc-50/70 focus:bg-white focus:outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 text-sm text-zinc-900 placeholder-zinc-400 transition'
                 placeholder="••••••••"/>
                 <button type="button" onClick={()=> setShowPassword(!showPassword)} className="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-400 hover:text-zinc-700 flex items-center justify-center cursor-pointer transition-colors">
                    {showPassword ? <EyeOffIcon size={15}/> : <EyeIcon size={15}/>}
                 </button>
              </div>
              
          </div>

          <button type="submit" disabled={loading} 
          className='w-full py-2.5 bg-zinc-900 hover:bg-zinc-800 text-white text-sm font-medium disabled:opacity-40 flex items-center justify-center cursor-pointer mt-2 rounded-xl transition shadow-xs'>
            {loading && <Loader2Icon className="animate-spin h-4 w-4 mr-2"/>}
            {isLogin ? "Sign in" : "Create account"}
          </button>
          
        </form>

      <p className='text-sm text-zinc-400 mt-8 pt-6 border-t border-zinc-100 font-sans'>
        {isLogin ? (
          <>
            New to BuilderAI?{" "}
            <Link to="/register" className="text-zinc-900 font-medium hover:underline" >
              Create an account
            </Link>
          </>
        ) : (
          <>
          Already have an account?{" "}
            <Link to="/login" className="text-zinc-900 font-medium hover:underline" >
             Sign in here
            </Link>
          </>
        )}
      </p>

        </div>
      </div>

    </div>
  )
}

export default AuthPage