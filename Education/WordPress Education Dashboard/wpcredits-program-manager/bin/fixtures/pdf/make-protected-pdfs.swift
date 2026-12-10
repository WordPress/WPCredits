// The protected PDFs bin/test-pdf-check.php reads (Scan release 2, IDB-01).
//
// Written by Apple's own PDF writers, CoreGraphics and PDFKit, so the encryption the scan checks
// is an implementation that is not the plugin's. Each file is one page with a drawn box and the
// invented title "Example agreement"; nothing in them is a real document. Run from this folder:
//
//   xcrun swift make-protected-pdfs.swift
//
// The passwords are invented and printed here on purpose: the fixtures are about whether a file
// opens without one, and "owner-example" and "user-example" protect nothing.
import CoreGraphics
import Foundation
import PDFKit

func page(_ path: String, _ info: [CFString: Any]) {
	var box = CGRect(x: 0, y: 0, width: 120, height: 60)
	var all = info
	all[kCGPDFContextTitle] = "Example agreement"
	guard let ctx = CGContext(URL(fileURLWithPath: path) as CFURL, mediaBox: &box, all as CFDictionary) else {
		print("could not write \(path)")
		return
	}
	ctx.beginPDFPage(nil)
	ctx.setFillColor(red: 0.2, green: 0.3, blue: 0.6, alpha: 1)
	ctx.fill(CGRect(x: 10, y: 10, width: 100, height: 40))
	ctx.endPDFPage()
	ctx.closePDF()
}

let owner = "owner-example"
let user = "user-example"

page("plain.pdf", [:])
// CoreGraphics: RC4 with a 40-bit key (/V 2 /R 3), and AES-128 (/V 4 /R 4), each with an owner
// password only (opens with none) and with a user password too (needs one to open).
page("owner-rc4-40.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextEncryptionKeyLength: 40, kCGPDFContextAllowsCopying: false])
page("owner-aes-128.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextEncryptionKeyLength: 128, kCGPDFContextAllowsCopying: false])
page("user-rc4-40.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextUserPassword: user, kCGPDFContextEncryptionKeyLength: 40])
page("user-aes-128.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextUserPassword: user, kCGPDFContextEncryptionKeyLength: 128])

// PDFKit: RC4 with a 128-bit key (/V 2 /R 3), written over the plain file.
let plain = PDFDocument(url: URL(fileURLWithPath: "plain.pdf"))!
_ = plain.write(to: URL(fileURLWithPath: "owner-rc4-128.pdf"), withOptions: [PDFDocumentWriteOption.ownerPasswordOption: owner])
_ = plain.write(to: URL(fileURLWithPath: "user-rc4-128.pdf"), withOptions: [PDFDocumentWriteOption.ownerPasswordOption: owner, PDFDocumentWriteOption.userPasswordOption: user])
